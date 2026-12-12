<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Voucher;
use App\Models\VoucherTarget;
use App\Models\VoucherUsage;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VoucherService
{
    /**
     * Validasi kode voucher terhadap isi keranjang, pelanggan, cabang, dan hitung nominal potongan.
     *
     * @param  array<int, array{product: Product, qty: float, selling_price: float, subtotal: float}>  $cartItems
     * @throws Exception
     */
    public function validateAndCalculate(
        string $code,
        array $cartItems,
        ?Customer $customer = null,
        ?int $branchId = null,
        float $manualDiscount = 0.0,
        bool $allowFreeItemSuggestion = false
    ): array {
        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            throw new Exception('Masukkan kode voucher terlebih dahulu.');
        }

        $voucher = Voucher::with(['targets.category', 'targets.product', 'branch'])
            ->whereRaw('UPPER(code) = ?', [$normalizedCode])
            ->first();

        if (!$voucher) {
            throw new Exception("Kode voucher '{$normalizedCode}' tidak ditemukan.");
        }

        if (!$voucher->status) {
            throw new Exception("Voucher '{$voucher->code}' sedang nonaktif.");
        }

        $now = Carbon::now();
        if ($voucher->valid_from && $now->lt($voucher->valid_from)) {
            throw new Exception("Voucher '{$voucher->code}' baru berlaku mulai {$voucher->valid_from->format('d/m/Y H:i')}.");
        }

        if ($voucher->valid_until && $now->gt($voucher->valid_until)) {
            throw new Exception("Voucher '{$voucher->code}' sudah kedaluwarsa sejak {$voucher->valid_until->format('d/m/Y H:i')}.");
        }

        if (!is_null($voucher->usage_limit) && $voucher->used_count >= $voucher->usage_limit) {
            $lastUsage = VoucherUsage::with('sale')->where('voucher_id', $voucher->id)->latest('used_at')->first();
            $invInfo = $lastUsage?->sale?->invoice_number ? " (terakhir dipakai pada nota {$lastUsage->sale->invoice_number})" : '';
            throw new Exception("Voucher '{$voucher->code}' sudah habis kuota / sudah pernah digunakan{$invInfo}.");
        }

        if (!is_null($voucher->branch_id) && $branchId !== null && (int) $voucher->branch_id !== (int) $branchId) {
            $branchName = $voucher->branch?->name ?? 'cabang lain';
            throw new Exception("Voucher '{$voucher->code}' hanya berlaku di cabang {$branchName}.");
        }

        if ($voucher->member_only && !$customer) {
            throw new Exception("Voucher '{$voucher->code}' khusus untuk pelanggan member terdaftar. Silakan pilih pelanggan terlebih dahulu.");
        }

        if (!empty($voucher->member_level)) {
            if (!$customer) {
                throw new Exception("Voucher '{$voucher->code}' khusus untuk member level " . strtoupper($voucher->member_level) . '. Silakan pilih pelanggan terlebih dahulu.');
            }
            $custLevel = $this->normalizeMemberLevel($customer->member_level);
            $reqLevel = $this->normalizeMemberLevel($voucher->member_level);
            if ($custLevel !== $reqLevel) {
                throw new Exception("Voucher '{$voucher->code}' khusus untuk member level " . strtoupper($reqLevel) . '.');
            }
        }

        if (!is_null($voucher->per_customer_limit) && $customer) {
            $customerUsed = VoucherUsage::where('voucher_id', $voucher->id)
                ->where('customer_id', $customer->id)
                ->count();
            if ($customerUsed >= $voucher->per_customer_limit) {
                throw new Exception("Pelanggan {$customer->name} sudah mencapai batas pemakaian voucher '{$voucher->code}' ({$voucher->per_customer_limit}x).");
            }
        }

        // Cocokkan item di keranjang dengan cakupan (scope_type) voucher
        $cartSubtotal = 0.0;
        $eligibleItems = [];
        $eligibleSubtotal = 0.0;

        $targetCategoryIds = $voucher->targets->pluck('category_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $targetProductIds = $voucher->targets->pluck('product_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $targetProductSkus = $voucher->targets->pluck('product_sku')->filter()->map(fn ($s) => strtoupper(trim((string) $s)))->values()->all();

        foreach ($cartItems as $item) {
            /** @var Product $prod */
            $prod = $item['product'];
            $lineSubtotal = max(0.0, (float) $item['subtotal']);
            $cartSubtotal += $lineSubtotal;

            $isEligible = false;
            if ($voucher->scope_type === 'all') {
                $isEligible = true;
            } elseif ($voucher->scope_type === 'category') {
                $isEligible = in_array((int) $prod->category_id, $targetCategoryIds, true);
            } elseif ($voucher->scope_type === 'product') {
                $prodSku = strtoupper(trim((string) $prod->sku));
                $isEligible = in_array((int) $prod->id, $targetProductIds, true)
                    || ($prodSku !== '' && in_array($prodSku, $targetProductSkus, true));
            }

            if ($isEligible) {
                $eligibleItems[] = $item;
                $eligibleSubtotal += $lineSubtotal;
            }
        }

        if (empty($eligibleItems)) {
            // UX Spesial untuk Voucher Tukar Produk Gratis: sarankan produk cabang agar kasir bisa 1-klik tambah ke keranjang
            if ($allowFreeItemSuggestion && $voucher->type === 'free_item' && $voucher->scope_type === 'product') {
                $suggested = $this->findBranchProductForVoucher($voucher, $branchId);
                if ($suggested) {
                    return [
                        'voucher' => $voucher,
                        'needs_product_add' => true,
                        'suggested_product' => $suggested,
                        'suggested_qty' => max(1, (int) $voucher->max_qty),
                        'discount_amount' => 0.0,
                        'eligible_subtotal' => 0.0,
                        'matched_product_names' => [$suggested->name],
                        'description' => "Produk gratis '{$suggested->name}' belum ada di keranjang.",
                    ];
                }
            }

            $targetDesc = $this->describeTargets($voucher);
            throw new Exception("Voucher '{$voucher->code}' hanya berlaku untuk {$targetDesc}. Tambahkan produk terkait ke keranjang terlebih dahulu.");
        }

        $minPurchase = (float) $voucher->min_purchase;
        $basisForMin = $voucher->scope_type === 'all' ? $cartSubtotal : $eligibleSubtotal;
        if ($minPurchase > 0 && $basisForMin < $minPurchase) {
            $scopeNote = $voucher->scope_type === 'all' ? 'total belanja' : 'subtotal produk yang memenuhi syarat';
            throw new Exception(
                "Minimal {$scopeNote} untuk voucher '{$voucher->code}' adalah Rp " . number_format($minPurchase, 0, ',', '.')
                . ' (saat ini Rp ' . number_format($basisForMin, 0, ',', '.') . ').'
            );
        }

        // Hitung potongan sesuai tipe voucher (fixed / percentage / free_item)
        $rawVoucherDiscount = 0.0;
        if ($voucher->type === 'percentage') {
            $rawVoucherDiscount = round(($eligibleSubtotal * (float) $voucher->value) / 100);
            if (!is_null($voucher->max_discount) && (float) $voucher->max_discount > 0) {
                $rawVoucherDiscount = min($rawVoucherDiscount, (float) $voucher->max_discount);
            }
            $rawVoucherDiscount = min($rawVoucherDiscount, $eligibleSubtotal);
        } elseif ($voucher->type === 'free_item') {
            $remainingFreeQty = (float) max(1, (int) $voucher->max_qty);
            foreach ($eligibleItems as $elItem) {
                if ($remainingFreeQty <= 0) {
                    break;
                }
                $qty = max(0.0, (float) $elItem['qty']);
                if ($qty <= 0) {
                    continue;
                }
                $effectiveUnitPrice = ((float) $elItem['subtotal']) / $qty;
                $freeUnits = min($qty, $remainingFreeQty);
                $rawVoucherDiscount += round($effectiveUnitPrice * $freeUnits);
                $remainingFreeQty -= $freeUnits;
            }
            $rawVoucherDiscount = min($rawVoucherDiscount, $eligibleSubtotal);
        } else {
            // fixed nominal
            $rawVoucherDiscount = min((float) $voucher->value, $eligibleSubtotal);
            if (!is_null($voucher->max_discount) && (float) $voucher->max_discount > 0) {
                $rawVoucherDiscount = min($rawVoucherDiscount, (float) $voucher->max_discount);
            }
        }

        // Boleh digabung dengan diskon manual, tapi total diskon tidak boleh melebihi subtotal
        $maxAllowedDiscount = max(0.0, $cartSubtotal - max(0.0, $manualDiscount));
        $finalDiscount = round(min($rawVoucherDiscount, $maxAllowedDiscount));

        $matchedNames = collect($eligibleItems)->map(fn ($i) => $i['product']->name)->unique()->values()->all();

        $description = match ($voucher->type) {
            'free_item' => "Tukar Produk Gratis ({$voucher->value_display})",
            'percentage' => "{$voucher->name} ({$voucher->value_display})",
            default => "{$voucher->name} (Potongan Rp " . number_format($finalDiscount, 0, ',', '.') . ')',
        };

        return [
            'voucher' => $voucher,
            'needs_product_add' => false,
            'suggested_product' => null,
            'suggested_qty' => 0,
            'discount_amount' => $finalDiscount,
            'eligible_subtotal' => $eligibleSubtotal,
            'matched_product_names' => $matchedNames,
            'description' => $description,
        ];
    }

    /**
     * Catat pemakaian voucher secara atomik saat checkout selesai.
     *
     * @throws Exception
     */
    public function recordUsage(Voucher $voucher, Sale $sale, float $discountAmount, int $userId): VoucherUsage
    {
        $locked = Voucher::where('id', $voucher->id)->lockForUpdate()->firstOrFail();

        if (!is_null($locked->usage_limit) && $locked->used_count >= $locked->usage_limit) {
            throw new Exception("Kuota voucher '{$locked->code}' baru saja habis. Silakan coba kode voucher lain.");
        }

        $locked->increment('used_count');

        return VoucherUsage::create([
            'voucher_id' => $locked->id,
            'sale_id' => $sale->id,
            'branch_id' => $sale->branch_id,
            'customer_id' => $sale->customer_id,
            'user_id' => $userId,
            'discount_amount' => $discountAmount,
            'used_at' => $sale->transaction_date ?? Carbon::now(),
        ]);
    }

    /**
     * Simpan target kategori / produk untuk sebuah voucher.
     */
    public function syncTargets(Voucher $voucher, string $scopeType, array $categoryIds = [], array $productIds = []): void
    {
        $voucher->targets()->delete();

        if ($scopeType === 'category' && !empty($categoryIds)) {
            $cats = Category::whereIn('id', $categoryIds)->get();
            foreach ($cats as $cat) {
                VoucherTarget::create([
                    'voucher_id' => $voucher->id,
                    'category_id' => $cat->id,
                ]);
            }
        } elseif ($scopeType === 'product' && !empty($productIds)) {
            $prods = Product::whereIn('id', $productIds)->get();
            foreach ($prods as $prod) {
                VoucherTarget::create([
                    'voucher_id' => $voucher->id,
                    'product_id' => $prod->id,
                    'product_sku' => $prod->sku,
                    'product_name' => $prod->name,
                ]);
            }
        }
    }

    /**
     * Generate banyak kode voucher unik sekaligus (Batch) untuk cetak kupon barcode.
     *
     * @return array{batch_code: string, vouchers: Collection<int, Voucher>}
     */
    public function generateBatch(array $data, int $userId): array
    {
        return DB::transaction(function () use ($data, $userId) {
            $quantity = max(1, min(200, (int) ($data['quantity'] ?? 10)));
            $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['prefix'] ?? 'VCR')) ?: 'VCR');
            $prefix = substr($prefix, 0, 10);
            $batchCode = 'BCH-' . Carbon::now()->format('Ymd-His');

            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $created = ActivityLogger::withoutLogging(function () use ($quantity, $prefix, $batchCode, $data, $userId, $alphabet) {
                $items = collect();
                for ($i = 0; $i < $quantity; $i++) {
                    $code = '';
                    do {
                        $rand = '';
                        for ($c = 0; $c < 6; $c++) {
                            $rand .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                        }
                        $code = "{$prefix}-{$rand}";
                    } while (Voucher::where('code', $code)->exists());

                    $voucher = Voucher::create([
                        'code' => $code,
                        'name' => $data['name'],
                        'batch_code' => $batchCode,
                        'type' => $data['type'],
                        'value' => $data['type'] === 'free_item' ? 0 : (float) ($data['value'] ?? 0),
                        'max_discount' => !empty($data['max_discount']) ? (float) $data['max_discount'] : null,
                        'max_qty' => $data['type'] === 'free_item' ? max(1, (int) ($data['max_qty'] ?? 1)) : 1,
                        'min_purchase' => (float) ($data['min_purchase'] ?? 0),
                        'scope_type' => $data['scope_type'] ?? 'all',
                        'usage_limit' => isset($data['usage_limit']) && $data['usage_limit'] !== '' && $data['usage_limit'] !== null
                            ? (int) $data['usage_limit']
                            : 1,
                        'used_count' => 0,
                        'per_customer_limit' => !empty($data['per_customer_limit']) ? (int) $data['per_customer_limit'] : null,
                        'branch_id' => !empty($data['branch_id']) ? (int) $data['branch_id'] : null,
                        'member_only' => !empty($data['member_only']),
                        'member_level' => !empty($data['member_level']) ? strtolower(trim((string) $data['member_level'])) : null,
                        'valid_from' => !empty($data['valid_from']) ? Carbon::parse($data['valid_from']) : null,
                        'valid_until' => !empty($data['valid_until']) ? Carbon::parse($data['valid_until']) : null,
                        'status' => true,
                        'notes' => $data['notes'] ?? null,
                        'created_by' => $userId,
                    ]);

                    $this->syncTargets(
                        $voucher,
                        $voucher->scope_type,
                        $data['category_ids'] ?? [],
                        $data['product_ids'] ?? []
                    );

                    $items->push($voucher);
                }

                return $items;
            });

            ActivityLogger::log(
                module: 'voucher',
                action: 'generated',
                description: "Generate batch voucher {$batchCode} ({$created->count()} kode unik: {$data['name']})",
                subject: $created->first(),
                newValues: [
                    'batch_code' => $batchCode,
                    'quantity' => $created->count(),
                    'name' => $data['name'],
                    'type' => $data['type'],
                ],
                branchId: !empty($data['branch_id']) ? (int) $data['branch_id'] : null
            );

            return [
                'batch_code' => $batchCode,
                'vouchers' => $created,
            ];
        });
    }

    private function findBranchProductForVoucher(Voucher $voucher, ?int $branchId): ?Product
    {
        $targetIds = $voucher->targets->pluck('product_id')->filter()->values()->all();
        $targetSkus = $voucher->targets->pluck('product_sku')->filter()->values()->all();

        $query = Product::with(['category', 'unit'])->active()->where('stock', '>', 0);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $query->where(function ($q) use ($targetIds, $targetSkus) {
            if (!empty($targetIds)) {
                $q->whereIn('id', $targetIds);
            }
            if (!empty($targetSkus)) {
                $q->orWhereIn('sku', $targetSkus);
            }
        });

        return $query->first();
    }

    private function describeTargets(Voucher $voucher): string
    {
        if ($voucher->scope_type === 'category') {
            $names = $voucher->targets->map(fn ($t) => $t->category?->name)->filter()->unique()->values()->all();
            return 'kategori: ' . (!empty($names) ? implode(', ', $names) : 'tertentu');
        }

        if ($voucher->scope_type === 'product') {
            $names = $voucher->targets->map(fn ($t) => $t->product_name ?: $t->product?->name ?: $t->product_sku)->filter()->unique()->values()->all();
            return 'produk: ' . (!empty($names) ? implode(', ', $names) : 'tertentu');
        }

        return 'produk di keranjang';
    }

    private function normalizeMemberLevel(?string $level): string
    {
        $norm = strtolower(trim((string) $level));
        if ($norm === 'silver') {
            return 'reseller';
        }
        if ($norm === 'gold') {
            return 'dapur';
        }
        return $norm;
    }
}

