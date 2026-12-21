<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\MemberLevel;
use App\Models\Product;
use App\Models\Voucher;
use App\Models\VoucherUsage;
use App\Services\BarcodeService;
use App\Services\VoucherService;
use App\Support\BranchContext;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VoucherController extends Controller
{
    public function __construct(
        protected VoucherService $voucherService
    ) {}

    public function index(Request $request)
    {
        $activeTab = $request->input('tab') === 'usages' ? 'usages' : 'vouchers';
        $branchId = BranchContext::currentBranchId();

        $query = Voucher::with(['branch', 'targets.category', 'targets.product'])
            ->latest('id');

        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            });
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('batch_code', 'like', "%{$search}%");
            });
        }

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($batch = $request->input('batch')) {
            $query->where('batch_code', $batch);
        }

        if ($statusFilter = $request->input('status_filter')) {
            $now = Carbon::now();
            if ($statusFilter === 'active') {
                $query->where('status', true)
                    ->where(function ($q) use ($now) {
                        $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now);
                    })
                    ->where(function ($q) {
                        $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
                    });
            } elseif ($statusFilter === 'exhausted') {
                $query->whereNotNull('usage_limit')->whereColumn('used_count', '>=', 'usage_limit');
            } elseif ($statusFilter === 'expired') {
                $query->whereNotNull('valid_until')->where('valid_until', '<', $now);
            } elseif ($statusFilter === 'inactive') {
                $query->where('status', false);
            }
        }

        $vouchers = $query->paginate(20)->withQueryString();

        // Daftar batch untuk filter cepat & cetak massal
        $batches = Voucher::whereNotNull('batch_code')
            ->selectRaw('batch_code, MAX(name) as name, COUNT(*) as total_codes, SUM(used_count) as total_used')
            ->groupBy('batch_code')
            ->orderByDesc('batch_code')
            ->limit(25)
            ->get();

        // Riwayat penukaran voucher
        $usagesQuery = VoucherUsage::with(['voucher', 'sale', 'customer', 'branch', 'user'])
            ->latest('used_at')
            ->latest('id');
        BranchContext::applyScope($usagesQuery);

        $usageStartDate = $request->input('start_date');
        $usageEndDate = $request->input('end_date');
        if ($usageStartDate && $usageEndDate) {
            $usagesQuery->whereBetween('used_at', [
                Carbon::parse($usageStartDate)->startOfDay(),
                Carbon::parse($usageEndDate)->endOfDay(),
            ]);
        }

        $usages = $usagesQuery->paginate(20, ['*'], 'usage_page')->withQueryString();

        // Ringkasan KPI
        $allVouchersScope = Voucher::query();
        if ($branchId !== null) {
            $allVouchersScope->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            });
        }

        $now = Carbon::now();
        $usageScope = VoucherUsage::query();
        BranchContext::applyScope($usageScope);

        $summary = [
            'total_vouchers' => (clone $allVouchersScope)->count(),
            'active_vouchers' => (clone $allVouchersScope)
                ->where('status', true)
                ->where(function ($q) use ($now) {
                    $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now);
                })
                ->where(function ($q) {
                    $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
                })
                ->count(),
            'total_usages' => (clone $usageScope)->count(),
            'total_discount_given' => (float) (clone $usageScope)->sum('discount_amount'),
        ];

        return view('vouchers.index', compact(
            'vouchers',
            'batches',
            'usages',
            'summary',
            'activeTab'
        ));
    }

    public function create(Request $request)
    {
        $mode = $request->input('mode') === 'batch' ? 'batch' : 'single';
        $branches = Branch::where('status', true)->orderByDesc('is_headquarters')->orderBy('name')->get();
        $categories = Category::where('status', true)->orderBy('name')->get();
        $memberLevels = MemberLevel::allOrdered();

        $branchId = BranchContext::currentBranchId();
        $productsQuery = Product::with(['category', 'unit', 'branch'])->active()->orderBy('name');
        if ($branchId !== null) {
            $productsQuery->where('branch_id', $branchId);
        }
        $products = $productsQuery->get();

        $canSelectBranch = BranchContext::canSwitchBranch();
        $defaultBranchId = $canSelectBranch ? null : BranchContext::operationalBranchId();

        return view('vouchers.create', compact('mode', 'branches', 'categories', 'memberLevels', 'products', 'canSelectBranch', 'defaultBranchId'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateVoucherInput($request, isBatch: false);
        if (!BranchContext::canSwitchBranch()) {
            $validated['branch_id'] = BranchContext::operationalBranchId();
        }

        $rawMemberLevel = strtolower(trim((string) ($validated['member_level'] ?? '')));
        if ($rawMemberLevel === '__member_only__') {
            $memberOnly = true;
            $resolvedMemberLevel = null;
        } elseif ($rawMemberLevel !== '') {
            $memberOnly = true;
            $resolvedMemberLevel = $rawMemberLevel;
        } else {
            $memberOnly = $request->boolean('member_only');
            $resolvedMemberLevel = null;
        }

        try {
            $voucher = Voucher::create([
                'code' => strtoupper(trim($validated['code'])),
                'name' => $validated['name'],
                'type' => $validated['type'],
                'value' => $validated['type'] === 'free_item' ? 0 : (float) ($validated['value'] ?? 0),
                'max_discount' => !empty($validated['max_discount']) ? (float) $validated['max_discount'] : null,
                'max_qty' => $validated['type'] === 'free_item' ? max(1, (int) ($validated['max_qty'] ?? 1)) : 1,
                'min_purchase' => (float) ($validated['min_purchase'] ?? 0),
                'scope_type' => $validated['scope_type'],
                'usage_limit' => isset($validated['usage_limit']) && $validated['usage_limit'] !== '' && $validated['usage_limit'] !== null
                    ? (int) $validated['usage_limit']
                    : null,
                'used_count' => 0,
                'per_customer_limit' => !empty($validated['per_customer_limit']) ? (int) $validated['per_customer_limit'] : null,
                'branch_id' => !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                'member_only' => $memberOnly,
                'member_level' => $resolvedMemberLevel,
                'valid_from' => !empty($validated['valid_from']) ? Carbon::parse($validated['valid_from']) : null,
                'valid_until' => !empty($validated['valid_until']) ? Carbon::parse($validated['valid_until']) : null,
                'status' => true,
                'notes' => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->voucherService->syncTargets(
                $voucher,
                $voucher->scope_type,
                $validated['category_ids'] ?? [],
                $validated['product_ids'] ?? []
            );

            return redirect()->route('vouchers.show', $voucher->id)
                ->with('success', "Voucher '{$voucher->code}' berhasil dibuat dan siap digunakan di kasir!");
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal membuat voucher: ' . $e->getMessage());
        }
    }

    public function generateBatch(Request $request)
    {
        $validated = $this->validateVoucherInput($request, isBatch: true);
        $rawMemberLevel = strtolower(trim((string) ($validated['member_level'] ?? '')));
        if ($rawMemberLevel === '__member_only__') {
            $validated['member_only'] = true;
            $validated['member_level'] = null;
        } elseif ($rawMemberLevel !== '') {
            $validated['member_only'] = true;
            $validated['member_level'] = $rawMemberLevel;
        } else {
            $validated['member_only'] = $request->boolean('member_only');
            $validated['member_level'] = null;
        }
        if (!BranchContext::canSwitchBranch()) {
            $validated['branch_id'] = BranchContext::operationalBranchId();
        }

        try {
            $result = $this->voucherService->generateBatch($validated, Auth::id());
            $batchCode = $result['batch_code'];
            $count = $result['vouchers']->count();

            return redirect()->route('vouchers.index', ['batch' => $batchCode])
                ->with('success', "{$count} kode voucher unik (Batch {$batchCode}) berhasil dibuat! Klik tombol Cetak Kupon Barcode untuk mencetak.")
                ->with('generated_batch_code', $batchCode);
        } catch (Exception $e) {
            return back()->withInput()->with('error', 'Gagal generate batch voucher: ' . $e->getMessage());
        }
    }

    public function show(Voucher $voucher)
    {
        $voucher->load(['branch', 'creator', 'targets.category', 'targets.product', 'usages.sale', 'usages.customer', 'usages.branch', 'usages.user']);
        $barcodeSvg = BarcodeService::generateSvg($voucher->code, 46, 1.5);

        return view('vouchers.show', compact('voucher', 'barcodeSvg'));
    }

    public function toggleStatus(Voucher $voucher)
    {
        $voucher->update(['status' => !$voucher->status]);
        $label = $voucher->status ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Voucher '{$voucher->code}' berhasil {$label}.");
    }

    public function destroy(Voucher $voucher)
    {
        if ($voucher->used_count > 0 || $voucher->usages()->exists()) {
            return back()->with('error', "Voucher '{$voucher->code}' sudah pernah digunakan dalam transaksi penjualan sehingga tidak dapat dihapus. Anda dapat menonaktifkannya.");
        }

        $code = $voucher->code;
        $voucher->delete();

        return redirect()->route('vouchers.index')
            ->with('success', "Voucher '{$code}' berhasil dihapus.");
    }

    /**
     * Halaman cetak kupon voucher dengan barcode (satuan, pilihan checkbox, maupun per batch).
     */
    public function printCoupons(Request $request)
    {
        $query = Voucher::with(['branch', 'targets.category', 'targets.product'])->orderBy('id');

        if ($request->filled('id')) {
            $query->where('id', (int) $request->input('id'));
        } elseif ($request->filled('batch')) {
            $query->where('batch_code', (string) $request->input('batch'));
        } elseif ($request->filled('ids')) {
            $ids = array_filter(array_map('intval', (array) $request->input('ids')));
            if (!empty($ids)) {
                $query->whereIn('id', $ids);
            }
        } else {
            // Default: cetak maksimal 24 voucher aktif terbaru
            $query->where('status', true)->latest('id')->limit(24);
        }

        $vouchers = $query->get();
        $storeProfile = BranchContext::storeProfile();

        $coupons = $vouchers->map(function (Voucher $v) {
            $targetSummary = 'Berlaku untuk Semua Produk';
            if ($v->scope_type === 'category') {
                $names = $v->targets->map(fn ($t) => $t->category?->name)->filter()->unique()->values()->all();
                $targetSummary = 'Khusus Kategori: ' . implode(', ', $names);
            } elseif ($v->scope_type === 'product') {
                $names = $v->targets->map(fn ($t) => $t->product_name ?: $t->product?->name ?: $t->product_sku)->filter()->unique()->values()->all();
                $targetSummary = 'Khusus Produk: ' . implode(', ', $names);
            }

            return [
                'voucher' => $v,
                'barcode_svg' => BarcodeService::generateSvg($v->code, 38, 1.3),
                'target_summary' => $targetSummary,
            ];
        });

        return view('vouchers.print', compact('coupons', 'storeProfile'));
    }

    /**
     * Endpoint AJAX untuk mengambil daftar voucher aktif yang tersedia di cabang kasir saat ini (untuk modal POS).
     */
    public function availableForPos(Request $request)
    {
        $branchId = BranchContext::operationalBranchId();
        $now = Carbon::now();

        $query = Voucher::with(['branch', 'targets.category', 'targets.product'])
            ->where('status', true)
            ->where(function ($q) use ($now) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', $now);
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit');
            });

        if ($branchId !== null) {
            $query->where(function ($q) use ($branchId) {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            });
        }

        if ($search = trim((string) $request->input('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%");
            });
        }

        $vouchers = $query->latest('id')->limit(50)->get()->map(function (Voucher $v) {
            $targetSummary = 'Semua Produk';
            if ($v->scope_type === 'category') {
                $names = $v->targets->map(fn ($t) => $t->category?->name)->filter()->unique()->values()->all();
                $targetSummary = 'Kategori: ' . (!empty($names) ? implode(', ', $names) : 'Tertentu');
            } elseif ($v->scope_type === 'product') {
                $names = $v->targets->map(fn ($t) => $t->product_name ?: $t->product?->name ?: $t->product_sku)->filter()->unique()->values()->all();
                $targetSummary = 'Produk: ' . (!empty($names) ? implode(', ', array_slice($names, 0, 3)) . (count($names) > 3 ? ' +' . (count($names) - 3) . ' lainnya' : '') : 'Tertentu');
            }

            $memberLabel = 'Umum & Member';
            if ($v->member_level) {
                $memberLabel = 'Khusus ' . strtoupper($v->member_level);
            } elseif ($v->member_only) {
                $memberLabel = 'Khusus Member';
            }

            return [
                'id' => $v->id,
                'code' => $v->code,
                'name' => $v->name,
                'type' => $v->type,
                'type_label' => $v->type_label,
                'value_display' => $v->value_display,
                'scope_type' => $v->scope_type,
                'scope_label' => $v->scope_label,
                'target_summary' => $targetSummary,
                'min_purchase' => (float) $v->min_purchase,
                'usage_limit' => $v->usage_limit,
                'used_count' => (int) $v->used_count,
                'remaining_quota' => $v->remaining_quota,
                'member_label' => $memberLabel,
                'valid_until' => $v->valid_until ? $v->valid_until->format('d/m/Y H:i') : null,
                'branch_name' => $v->branch?->name ?? 'Semua Cabang',
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $vouchers,
        ]);
    }

    /**
     * Endpoint AJAX untuk Kasir (POS) mengecek & menerapkan kode voucher.
     */
    public function validateForPos(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'exists:products,id'],
            'items.*.qty' => ['required_with:items', 'numeric', 'gt:0'],
            'items.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.subtotal' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'manual_discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $customer = !empty($validated['customer_id']) ? Customer::find((int) $validated['customer_id']) : null;
            $branchId = BranchContext::operationalBranchId();
            $cartItems = [];

            foreach ($validated['items'] ?? [] as $row) {
                $product = Product::find($row['product_id']);
                if (!$product) {
                    continue;
                }
                $qty = (float) $row['qty'];
                $price = isset($row['selling_price']) ? (float) $row['selling_price'] : $product->getPriceForLevel($customer?->member_level);
                $lineDiscount = (float) ($row['discount'] ?? 0);
                $lineSubtotal = isset($row['subtotal']) ? (float) $row['subtotal'] : max(0.0, round(($price * $qty) - $lineDiscount, 2));

                $cartItems[] = [
                    'product' => $product,
                    'qty' => $qty,
                    'selling_price' => $price,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $result = $this->voucherService->validateAndCalculate(
                code: $validated['code'],
                cartItems: $cartItems,
                customer: $customer,
                branchId: $branchId,
                manualDiscount: (float) ($validated['manual_discount'] ?? 0),
                allowFreeItemSuggestion: true
            );

            $voucher = $result['voucher'];
            $suggestedProductPayload = null;
            if (!empty($result['needs_product_add']) && !empty($result['suggested_product'])) {
                $sp = $result['suggested_product'];
                $suggestedProductPayload = [
                    'id' => $sp->id,
                    'name' => $sp->name,
                    'sku' => $sp->sku,
                    'selling_price' => (float) $sp->selling_price,
                    'final_price' => (float) $sp->final_price,
                    'stock' => (float) $sp->stock,
                    'unit' => $sp->unit?->short_name ?? 'pcs',
                    'resolved_member_prices' => $sp->resolved_member_prices,
                ];
            }

            return response()->json([
                'success' => true,
                'needs_product_add' => (bool) ($result['needs_product_add'] ?? false),
                'suggested_product' => $suggestedProductPayload,
                'suggested_qty' => (int) ($result['suggested_qty'] ?? 1),
                'voucher' => [
                    'id' => $voucher->id,
                    'code' => $voucher->code,
                    'name' => $voucher->name,
                    'type' => $voucher->type,
                    'type_label' => $voucher->type_label,
                    'scope_type' => $voucher->scope_type,
                    'value_display' => $voucher->value_display,
                    'description' => $result['description'],
                ],
                'discount_amount' => (float) $result['discount_amount'],
                'eligible_subtotal' => (float) $result['eligible_subtotal'],
                'matched_product_names' => $result['matched_product_names'],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    private function validateVoucherInput(Request $request, bool $isBatch): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', 'in:fixed,percentage,free_item'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'max_qty' => ['nullable', 'integer', 'min:1', 'max:100'],
            'min_purchase' => ['nullable', 'numeric', 'min:0'],
            'scope_type' => ['required', 'string', 'in:all,category,product'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['exists:categories,id'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['exists:products,id'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'member_only' => ['nullable', 'boolean'],
            'member_level' => ['nullable', 'string', 'max:50'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($isBatch) {
            $rules['prefix'] = ['required', 'string', 'max:10'];
            $rules['quantity'] = ['required', 'integer', 'min:1', 'max:200'];
        } else {
            $rules['code'] = ['required', 'string', 'max:60', 'unique:vouchers,code'];
        }

        // Bersihkan format ribuan pada input nominal jika ada
        foreach (['value', 'max_discount', 'min_purchase'] as $moneyField) {
            if ($request->filled($moneyField) && is_string($request->input($moneyField))) {
                $clean = str_replace(['Rp', 'rp', ' ', '.'], '', $request->input($moneyField));
                $clean = str_replace(',', '.', $clean);
                $request->merge([$moneyField => $clean]);
            }
        }

        if (!$isBatch && $request->filled('code')) {
            $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        }

        $validated = $request->validate($rules, [
            'code.required' => 'Kode voucher wajib diisi.',
            'code.unique' => 'Kode voucher sudah terdaftar, gunakan kode lain.',
            'name.required' => 'Nama program / keterangan voucher wajib diisi.',
            'valid_until.after_or_equal' => 'Tanggal berakhir harus lebih besar atau sama dengan tanggal mulai.',
        ]);

        if ($validated['type'] === 'percentage' && ((float) ($validated['value'] ?? 0) <= 0 || (float) $validated['value'] > 100)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'value' => 'Persentase diskon harus antara 1% sampai 100%.',
            ]);
        }

        if ($validated['type'] === 'fixed' && (float) ($validated['value'] ?? 0) <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'value' => 'Nominal potongan voucher harus lebih besar dari Rp 0.',
            ]);
        }

        if ($validated['scope_type'] === 'category' && empty($validated['category_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'category_ids' => 'Pilih minimal satu kategori target untuk voucher ini.',
            ]);
        }

        if ($validated['scope_type'] === 'product' && empty($validated['product_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'product_ids' => 'Pilih minimal satu produk target untuk voucher ini.',
            ]);
        }

        return $validated;
    }
}

