<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPointHistory;
use App\Models\MemberLevel;
use App\Models\PointRedemption;
use App\Models\PointReward;
use App\Models\Product;
use App\Services\LoyaltyPointService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class LoyaltyPointController extends Controller
{
    public function __construct(
        protected LoyaltyPointService $loyaltyPointService
    ) {}

    public function index(Request $request)
    {
        $config = $this->loyaltyPointService->getConfig();
        $canManageSettings = Auth::user()->hasPermission('settings.manage');

        $hasHistoryFilter = $request->hasAny(['search', 'customer_id', 'type', 'start_date', 'end_date', 'page']);
        $defaultTab = $canManageSettings ? 'settings' : 'rewards';
        $activeTab = $request->input('tab', $hasHistoryFilter ? 'history' : $defaultTab);
        if (!in_array($activeTab, ['rewards', 'settings', 'history'], true)) {
            $activeTab = $defaultTab;
        }

        $query = CustomerPointHistory::with(['customer', 'sale', 'saleReturn', 'pointRedemption', 'user'])
            ->latest('created_at')
            ->latest('id');
        BranchContext::applyScope($query, 'branch_id');

        if ($customerId = $request->input('customer_id')) {
            $query->where('customer_id', (int) $customerId);
        }

        if ($type = $request->input('type')) {
            if (in_array($type, ['earned', 'returned', 'redeemed', 'reset', 'adjustment'], true)) {
                $query->where('type', $type);
            }
        }

        if ($startDate = $request->input('start_date')) {
            $query->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
        }

        if ($endDate = $request->input('end_date')) {
            $query->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%")
                          ->orWhere('code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('sale', function ($sub) use ($search) {
                      $sub->where('invoice_number', 'like', "%{$search}%");
                  })
                  ->orWhereHas('saleReturn', function ($sub) use ($search) {
                      $sub->where('return_number', 'like', "%{$search}%");
                  })
                  ->orWhereHas('pointRedemption', function ($sub) use ($search) {
                      $sub->where('redemption_number', 'like', "%{$search}%");
                  });
            });
        }

        $summaryBase = clone $query;
        $summaryRows = $summaryBase->reorder()->get(['type', 'points']);
        $summary = [
            'total_earned' => (int) $summaryRows->where('type', 'earned')->sum('points'),
            'total_returned' => (int) abs($summaryRows->where('type', 'returned')->sum('points')),
            'total_redeemed' => (int) abs($summaryRows->where('type', 'redeemed')->sum('points')),
            'total_reset' => (int) abs($summaryRows->where('type', 'reset')->sum('points')),
            'net_points' => (int) $summaryRows->sum('points'),
            'total_records' => $summaryRows->count(),
        ];

        $histories = $query->paginate(20)->withQueryString();
        $customers = Customer::orderBy('name')->get(['id', 'code', 'name', 'points', 'member_level']);
        $selectedCustomer = $customerId ? $customers->firstWhere('id', (int) $customerId) : null;

        // Katalog reward & produk cabang aktif
        $rewardsQuery = PointReward::with(['product.unit'])->orderBy('points_required')->orderBy('name');
        BranchContext::applyScope($rewardsQuery, 'branch_id');
        if (!$canManageSettings) {
            $rewardsQuery->where('is_active', true);
        }
        $rewards = $rewardsQuery->get();

        $productsQuery = Product::with('unit')->where('status', true)->orderBy('name');
        BranchContext::applyScope($productsQuery, 'branch_id');
        $products = $productsQuery->get(['id', 'sku', 'name', 'stock', 'unit_id']);

        $memberLevels = MemberLevel::allOrdered();

        // Data ringkas untuk preview reset massal
        $bulkResetStats = [
            'all' => [
                'customers' => $customers->where('points', '>', 0)->count(),
                'points' => (int) $customers->where('points', '>', 0)->sum('points'),
            ],
            'by_level' => [],
        ];
        foreach ($memberLevels as $lvl) {
            $slug = strtolower((string) $lvl->slug);
            $matched = $customers->filter(function ($c) use ($slug) {
                $cLvl = strtolower((string) $c->member_level);
                if ($cLvl === 'silver') $cLvl = 'reseller';
                if ($cLvl === 'gold') $cLvl = 'dapur';
                return $cLvl === $slug && $c->points > 0;
            });
            $bulkResetStats['by_level'][$slug] = [
                'customers' => $matched->count(),
                'points' => (int) $matched->sum('points'),
            ];
        }

        return view('loyalty_points.index', compact(
            'config',
            'activeTab',
            'histories',
            'summary',
            'customers',
            'selectedCustomer',
            'rewards',
            'products',
            'memberLevels',
            'bulkResetStats',
            'canManageSettings'
        ));
    }

    public function update(Request $request)
    {
        $oldConfig = $this->loyaltyPointService->getConfig();

        $cleanNumber = function ($val) {
            if ($val === null || $val === '') {
                return null;
            }
            return str_replace(['.', 'Rp', ' '], '', (string) $val);
        };

        $request->merge([
            'amount_step' => $cleanNumber($request->input('amount_step')),
            'min_purchase' => $cleanNumber($request->input('min_purchase')) ?? '0',
        ]);

        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'mode' => ['required', 'in:amount,qty,combined'],
            'amount_basis' => ['required', 'in:grand_total,product_net_sales'],
            'amount_step' => ['required', 'numeric', 'min:1'],
            'amount_points' => ['required', 'integer', 'min:0'],
            'qty_step' => ['required', 'numeric', 'min:0.001'],
            'qty_points' => ['required', 'integer', 'min:0'],
            'min_purchase' => ['nullable', 'numeric', 'min:0'],
        ], [
            'mode.required' => 'Mode perhitungan poin wajib dipilih.',
            'amount_step.required' => 'Nominal kelipatan pembelian wajib diisi.',
            'amount_step.min' => 'Nominal kelipatan pembelian minimal Rp 1.',
            'qty_step.required' => 'Jumlah qty kelipatan barang wajib diisi.',
            'qty_step.min' => 'Jumlah qty kelipatan barang harus lebih dari 0.',
        ]);

        $payload = [
            'enabled' => $request->boolean('enabled'),
            'mode' => $validated['mode'],
            'amount_basis' => $validated['amount_basis'],
            'amount_step' => (float) $validated['amount_step'],
            'amount_points' => (int) $validated['amount_points'],
            'qty_step' => (float) $validated['qty_step'],
            'qty_points' => (int) $validated['qty_points'],
            'min_purchase' => (float) ($validated['min_purchase'] ?? 0),
        ];

        $this->loyaltyPointService->saveConfig($payload);

        ActivityLogger::log(
            module: 'setting',
            action: 'updated',
            description: 'Memperbarui pengaturan Poin Loyalitas pelanggan (mode: ' . $payload['mode'] . ', status: ' . ($payload['enabled'] ? 'Aktif' : 'Nonaktif') . ')',
            oldValues: $oldConfig,
            newValues: $payload
        );

        return redirect()
            ->route('loyalty-points.index', ['tab' => 'settings'])
            ->with('success', 'Pengaturan Poin Loyalitas berhasil disimpan.');
    }

    public function storeReward(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'points_required' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'exists:products,id'],
            'product_qty' => ['nullable', 'numeric', 'min:0.001'],
            'quota_remaining' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama hadiah/reward wajib diisi.',
            'points_required.required' => 'Jumlah poin yang dibutuhkan wajib diisi.',
            'points_required.min' => 'Minimal 1 poin.',
        ]);

        $reward = PointReward::create([
            'branch_id' => BranchContext::operationalBranchId(),
            'name' => trim($validated['name']),
            'points_required' => (int) $validated['points_required'],
            'product_id' => $validated['product_id'] ?? null,
            'product_qty' => !empty($validated['product_id']) ? (float) ($validated['product_qty'] ?? 1) : 1,
            'quota_remaining' => ($request->filled('quota_remaining')) ? (int) $validated['quota_remaining'] : null,
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        ActivityLogger::log(
            module: 'customer',
            action: 'created',
            description: "Menambah katalog reward poin: {$reward->name} ({$reward->points_required} poin)",
            subject: $reward
        );

        return redirect()
            ->route('loyalty-points.index', ['tab' => 'rewards'])
            ->with('success', "Reward '{$reward->name}' berhasil ditambahkan ke katalog.");
    }

    public function updateReward(Request $request, PointReward $reward)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'points_required' => ['required', 'integer', 'min:1'],
            'product_id' => ['nullable', 'exists:products,id'],
            'product_qty' => ['nullable', 'numeric', 'min:0.001'],
            'quota_remaining' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $reward->update([
            'name' => trim($validated['name']),
            'points_required' => (int) $validated['points_required'],
            'product_id' => $validated['product_id'] ?? null,
            'product_qty' => !empty($validated['product_id']) ? (float) ($validated['product_qty'] ?? 1) : 1,
            'quota_remaining' => ($request->filled('quota_remaining')) ? (int) $validated['quota_remaining'] : null,
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', false),
        ]);

        ActivityLogger::log(
            module: 'customer',
            action: 'updated',
            description: "Memperbarui katalog reward poin: {$reward->name} ({$reward->points_required} poin)",
            subject: $reward
        );

        return redirect()
            ->route('loyalty-points.index', ['tab' => 'rewards'])
            ->with('success', "Reward '{$reward->name}' berhasil diperbarui.");
    }

    public function destroyReward(PointReward $reward)
    {
        $name = $reward->name;
        $reward->delete();

        ActivityLogger::log(
            module: 'customer',
            action: 'deleted',
            description: "Menghapus katalog reward poin: {$name}"
        );

        return redirect()
            ->route('loyalty-points.index', ['tab' => 'rewards'])
            ->with('success', "Reward '{$name}' berhasil dihapus.");
    }

    public function redeem(Request $request)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'point_reward_id' => ['required', 'exists:point_rewards,id'],
            'quantity' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'customer_id.required' => 'Pilih pelanggan yang akan menukar poin.',
            'point_reward_id.required' => 'Pilih hadiah/reward yang akan ditukar.',
        ]);

        $customer = Customer::findOrFail((int) $validated['customer_id']);
        $reward = PointReward::findOrFail((int) $validated['point_reward_id']);

        try {
            $redemption = $this->loyaltyPointService->redeemReward(
                customer: $customer,
                reward: $reward,
                quantity: (int) $validated['quantity'],
                userId: Auth::id(),
                notes: $validated['notes'] ?? null
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Penukaran gagal: ' . $e->getMessage());
        }

        $receiptUrl = route('loyalty-points.redemptions.receipt', $redemption->id);

        return back()
            ->with('success', "Penukaran berhasil! {$redemption->customer->name} menukar {$redemption->points_used} poin untuk '{$redemption->reward_name}' (Bukti: #{$redemption->redemption_number}).")
            ->with('last_redemption_receipt_url', $receiptUrl)
            ->with('last_redemption_number', $redemption->redemption_number);
    }

    public function redemptionReceipt(PointRedemption $redemption)
    {
        $redemption->load(['customer', 'product.unit', 'user', 'branch', 'history']);
        $storeProfile = BranchContext::storeProfile();

        return view('loyalty_points.receipt', compact('redemption', 'storeProfile'));
    }

    public function resetCustomer(Request $request, Customer $customer)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'reason.required' => 'Alasan reset poin wajib diisi.',
        ]);

        $history = $this->loyaltyPointService->resetCustomerPoints(
            customer: $customer,
            reason: trim($validated['reason']),
            userId: Auth::id()
        );

        if (!$history) {
            return back()->with('error', "Saldo poin {$customer->name} sudah 0, tidak ada poin yang di-reset.");
        }

        return back()->with('success', "Poin pelanggan {$customer->name} berhasil di-reset ({$history->balance_before} → 0).");
    }

    public function resetBulk(Request $request)
    {
        $validated = $request->validate([
            'member_level' => ['nullable', 'string', 'max:50'],
            'reason' => ['required', 'string', 'max:255'],
            'confirm_reset' => ['required', 'in:RESET'],
        ], [
            'reason.required' => 'Alasan reset poin massal wajib diisi.',
            'confirm_reset.required' => 'Ketik RESET untuk mengonfirmasi reset poin massal.',
            'confirm_reset.in' => 'Kata konfirmasi harus persis: RESET.',
        ]);

        $result = $this->loyaltyPointService->resetBulkPoints(
            memberLevel: $validated['member_level'] ?? null,
            reason: trim($validated['reason']),
            userId: Auth::id()
        );

        if ($result['affected_customers'] === 0) {
            return redirect()
                ->route('loyalty-points.index', ['tab' => 'settings'])
                ->with('error', 'Tidak ada pelanggan dengan saldo poin > 0 pada target yang dipilih.');
        }

        return redirect()
            ->route('loyalty-points.index', ['tab' => 'history'])
            ->with('success', "Reset poin massal selesai: {$result['affected_customers']} pelanggan, total " . number_format($result['total_points_reset']) . ' poin di-reset ke 0.');
    }
}
