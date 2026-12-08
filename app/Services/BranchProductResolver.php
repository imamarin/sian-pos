<?php

namespace App\Services;

use App\Models\Product;

/**
 * Menyelesaikan / mengkloning produk secara otomatis ke cabang tujuan
 * saat Tim Gudang Cabang mengambil barang dari stok Owner atau saat Transfer Stok Antar Cabang.
 * Menjaga Opsi 2 (setiap cabang punya data produk, harga & stok terpisah 100%).
 */
class BranchProductResolver
{
    public static function findOrCloneForBranch(Product $sourceProduct, int $targetBranchId, ?float $overrideCostPrice = null): Product
    {
        if ((int) $sourceProduct->branch_id === $targetBranchId) {
            return $sourceProduct;
        }

        // 1. Cari berdasarkan SKU di cabang tujuan
        $existing = Product::where('branch_id', $targetBranchId)
            ->where('sku', $sourceProduct->sku)
            ->first();

        // 2. Fallback: cari berdasarkan barcode (jika ada)
        if (!$existing && !empty($sourceProduct->barcode)) {
            $existing = Product::where('branch_id', $targetBranchId)
                ->where('barcode', $sourceProduct->barcode)
                ->first();
        }

        // 3. Fallback: cari berdasarkan nama persis di cabang tujuan
        if (!$existing) {
            $existing = Product::where('branch_id', $targetBranchId)
                ->where('name', $sourceProduct->name)
                ->first();
        }

        if ($existing) {
            return $existing;
        }

        // 4. Jika produk belum ada di cabang tujuan, buat otomatis produk baru khusus cabang tersebut dengan stok awal 0
        $sku = $sourceProduct->sku;
        if (Product::where('branch_id', $targetBranchId)->where('sku', $sku)->exists()) {
            $sku = $sku . '-B' . $targetBranchId;
        }

        $barcode = $sourceProduct->barcode;
        if ($barcode && Product::where('branch_id', $targetBranchId)->where('barcode', $barcode)->exists()) {
            $barcode = null;
        }

        return Product::create([
            'branch_id' => $targetBranchId,
            'category_id' => $sourceProduct->category_id,
            'unit_id' => $sourceProduct->unit_id,
            'sku' => $sku,
            'barcode' => $barcode,
            'name' => $sourceProduct->name,
            'cost_price' => $overrideCostPrice !== null ? $overrideCostPrice : $sourceProduct->cost_price,
            'selling_price' => $sourceProduct->selling_price,
            'price_silver' => $sourceProduct->price_silver,
            'price_gold' => $sourceProduct->price_gold,
            'price_platinum' => $sourceProduct->price_platinum,
            'member_prices' => $sourceProduct->member_prices,
            'discount_type' => $sourceProduct->discount_type,
            'discount_value' => $sourceProduct->discount_value,
            'stock' => 0,
            'min_stock' => $sourceProduct->min_stock,
            'image' => $sourceProduct->image,
            'status' => true,
        ]);
    }
}

