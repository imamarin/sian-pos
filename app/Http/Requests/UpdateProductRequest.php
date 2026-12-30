<?php

namespace App\Http\Requests;

use App\Support\BranchContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawMemberPrices = is_array($this->member_prices) ? $this->member_prices : [];
        $cleanMemberPrices = [];

        foreach ($rawMemberPrices as $slug => $val) {
            $cleaned = str_replace(['.', 'Rp', ' '], '', (string) $val);
            if ($cleaned !== '' && is_numeric($cleaned) && (float) $cleaned > 0) {
                $cleanMemberPrices[strtolower((string) $slug)] = (float) $cleaned;
            }
        }

        $priceSilver = !empty($this->price_silver)
            ? str_replace(['.', 'Rp', ' '], '', (string) $this->price_silver)
            : ($cleanMemberPrices['reseller'] ?? null);

        $priceGold = !empty($this->price_gold)
            ? str_replace(['.', 'Rp', ' '], '', (string) $this->price_gold)
            : ($cleanMemberPrices['dapur'] ?? null);

        if ($priceSilver && !isset($cleanMemberPrices['reseller'])) {
            $cleanMemberPrices['reseller'] = (float) $priceSilver;
        }
        if ($priceGold && !isset($cleanMemberPrices['dapur'])) {
            $cleanMemberPrices['dapur'] = (float) $priceGold;
        }

        $stockRaw = $this->stock;
        $normalizedStock = $stockRaw !== null && $stockRaw !== ''
            ? str_replace(',', '.', str_replace(' ', '', (string) $stockRaw))
            : null;

        $this->merge([
            'cost_price' => $this->cost_price !== null ? str_replace(['.', 'Rp', ' '], '', (string) $this->cost_price) : null,
            'selling_price' => $this->selling_price !== null ? str_replace(['.', 'Rp', ' '], '', (string) $this->selling_price) : null,
            'discount_value' => $this->discount_value !== null ? str_replace(['.', 'Rp', ' '], '', (string) $this->discount_value) : null,
            'price_silver' => $priceSilver,
            'price_gold' => $priceGold,
            'price_platinum' => !empty($this->price_platinum) ? str_replace(['.', 'Rp', ' '], '', (string) $this->price_platinum) : null,
            'member_prices' => $cleanMemberPrices,
            'stock' => $normalizedStock,
        ]);
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $productId = $product->id;
        $branchId = $product->branch_id ?? BranchContext::operationalBranchId();

        return [
            'category_id' => ['required', 'exists:categories,id'],
            'unit_id' => ['required', 'exists:units,id'],
            'sku' => ['required', 'string', 'max:100', Rule::unique('products', 'sku')->where(fn ($q) => $q->where('branch_id', $branchId))->ignore($productId)],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->where(fn ($q) => $q->where('branch_id', $branchId))->ignore($productId)],
            'name' => ['required', 'string', 'max:255'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'price_silver' => ['nullable', 'numeric', 'min:0'],
            'price_gold' => ['nullable', 'numeric', 'min:0'],
            'price_platinum' => ['nullable', 'numeric', 'min:0'],
            'member_prices' => ['nullable', 'array'],
            'member_prices.*' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['nullable', 'numeric', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'discount_type' => ['nullable', 'string', 'in:fixed,percentage'],
            'discount_value' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'boolean'],
        ];
    }
}
