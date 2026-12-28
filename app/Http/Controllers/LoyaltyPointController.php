<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerPointHistory;
use App\Services\LoyaltyPointService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;

class LoyaltyPointController extends Controller
{
    public function __construct(
        protected LoyaltyPointService $loyaltyPointService
    ) {}

    public function index(Request $request)
    {
        $config = $this->loyaltyPointService->getConfig();

        $hasHistoryFilter = $request->hasAny(['search', 'customer_id', 'type', 'start_date', 'end_date', 'page']);
        $activeTab = $request->input('tab', $hasHistoryFilter ? 'history' : 'settings');
        if (!in_array($activeTab, ['settings', 'history'], true)) {
            $activeTab = 'settings';
        }

        $query = CustomerPointHistory::with(['customer', 'sale', 'saleReturn', 'user'])
            ->latest('created_at')
            ->latest('id');
        BranchContext::applyScope($query, 'branch_id');

        if ($customerId = $request->input('customer_id')) {
            $query->where('customer_id', (int) $customerId);
        }

        if ($type = $request->input('type')) {
            if (in_array($type, ['earned', 'returned', 'adjustment'], true)) {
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
                  });
            });
        }

        $summaryBase = clone $query;
        $summaryRows = $summaryBase->reorder()->get(['type', 'points']);
        $summary = [
            'total_earned' => (int) $summaryRows->where('points', '>', 0)->sum('points'),
            'total_returned' => (int) abs($summaryRows->where('points', '<', 0)->sum('points')),
            'net_points' => (int) $summaryRows->sum('points'),
            'total_records' => $summaryRows->count(),
        ];

        $histories = $query->paginate(20)->withQueryString();
        $customers = Customer::orderBy('name')->get(['id', 'code', 'name', 'points']);
        $selectedCustomer = $customerId ? $customers->firstWhere('id', (int) $customerId) : null;

        return view('loyalty_points.index', compact(
            'config',
            'activeTab',
            'histories',
            'summary',
            'customers',
            'selectedCustomer'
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
}
