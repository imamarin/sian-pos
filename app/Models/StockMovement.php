<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'product_id',
        'user_id',
        'type',
        'reference_type',
        'reference_id',
        'qty_in',
        'qty_out',
        'stock_before',
        'stock_after',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'qty_in' => 'float',
            'qty_out' => 'float',
            'stock_before' => 'float',
            'stock_after' => 'float',
        ];
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }

    public function getIsDamagedReturnAttribute(): bool
    {
        return $this->type === 'adjustment' && $this->reference_type === SaleReturn::class;
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'initial' => 'Stok Awal',
            'purchase' => $this->reference_type === PurchaseReceipt::class ? 'Pengambilan Gudang' : 'Pembelian Masuk',
            'sale' => 'Penjualan Kasir',
            'sale_return' => $this->qty_out > 0 ? 'Tukar Barang (Keluar)' : 'Retur Jual (Layak)',
            'purchase_return' => 'Retur Supplier',
            'opname' => 'Stok Opname',
            'adjustment' => $this->is_damaged_return
                ? 'Retur Rusak (Non-Stok)'
                : ($this->reference_type === StockTransfer::class
                    ? ($this->qty_in > 0 ? 'Transfer Masuk Cabang' : 'Transfer Keluar Cabang')
                    : ($this->qty_in > 0 ? 'Masuk Manual' : 'Keluar Manual')),
            default => ucfirst((string) $this->type),
        };
    }

    public function getTypeBadgeClassAttribute(): string
    {
        return match ($this->type) {
            'initial' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            'purchase' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'sale' => 'bg-success-subtle text-success border border-success-subtle',
            'sale_return' => $this->qty_out > 0
                ? 'bg-primary-subtle text-primary border border-primary-subtle'
                : 'bg-info-subtle text-info border border-info-subtle',
            'purchase_return' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'opname' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'adjustment' => $this->is_damaged_return
                ? 'bg-danger-subtle text-danger border border-danger-subtle'
                : ($this->qty_in > 0
                    ? 'bg-success-subtle text-success border border-success-subtle'
                    : 'bg-danger-subtle text-danger border border-danger-subtle'),
            default => 'bg-light text-dark border',
        };
    }

    public function getReferenceUrlAttribute(): ?string
    {
        if (!$this->reference_type || !$this->reference_id) {
            return null;
        }

        return match ($this->reference_type) {
            Sale::class => route('sales.show', $this->reference_id),
            Purchase::class => route('purchases.show', $this->reference_id),
            PurchaseReceipt::class => route('purchase-receipts.show', $this->reference_id),
            SaleReturn::class => route('returns.sales.show', $this->reference_id),
            PurchaseReturn::class => route('returns.purchases.show', $this->reference_id),
            StockOpname::class => route('stock-opnames.show', $this->reference_id),
            StockTransfer::class => route('stock-transfers.show', $this->reference_id),
            default => null,
        };
    }
}
