<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'user_name',
        'branch_id',
        'module',
        'action',
        'description',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public static function moduleLabels(): array
    {
        return [
            'auth' => 'Keamanan & Login',
            'sale' => 'Penjualan (POS)',
            'cash' => 'Shift & Kas Laci',
            'product' => 'Produk & Harga',
            'category' => 'Kategori & Satuan',
            'stock' => 'Stok & Opname',
            'transfer' => 'Transfer Cabang',
            'purchase' => 'Pembelian (PO) & Gudang',
            'debt' => 'Hutang & Piutang',
            'return' => 'Retur Barang',
            'voucher' => 'Voucher & Promo',
            'customer' => 'Pelanggan & Supplier',
            'user' => 'User, Role & Cabang',
            'setting' => 'Pengaturan Sistem',
        ];
    }

    public static function actionLabels(): array
    {
        return [
            'login' => 'Login',
            'login_failed' => 'Login Gagal',
            'logout' => 'Logout',
            'switch_branch' => 'Pindah Cabang',
            'created' => 'Tambah Data',
            'updated' => 'Ubah Data',
            'deleted' => 'Hapus Data',
            'checkout' => 'Transaksi POS',
            'opened' => 'Buka Shift',
            'closed' => 'Tutup Shift',
            'adjusted' => 'Penyesuaian',
            'received' => 'Ambil Gudang',
            'transferred' => 'Transfer Stok',
            'paid' => 'Pembayaran',
            'returned' => 'Retur',
            'generated' => 'Generate Batch',
            'cleared' => 'Bersihkan Log',
        ];
    }

    public function getModuleLabelAttribute(): string
    {
        return self::moduleLabels()[$this->module] ?? ucfirst((string) $this->module);
    }

    public function getActionLabelAttribute(): string
    {
        return self::actionLabels()[$this->action] ?? ucfirst((string) $this->action);
    }

    public function getActionBadgeClassAttribute(): string
    {
        return match ($this->action) {
            'created', 'opened', 'received', 'generated' => 'bg-success-subtle text-success border border-success-subtle',
            'updated', 'adjusted', 'switch_branch' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'deleted', 'login_failed', 'cleared' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'checkout', 'paid', 'transferred' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'returned', 'closed' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
            default => 'bg-secondary-subtle text-secondary border',
        };
    }

    public function getHasChangesAttribute(): bool
    {
        return !empty($this->old_values) || !empty($this->new_values);
    }

    public function getSubjectUrlAttribute(): ?string
    {
        if (!$this->subject_type || !$this->subject_id) {
            return null;
        }

        return match ($this->subject_type) {
            Sale::class => route('sales.show', $this->subject_id),
            Product::class => route('products.show', $this->subject_id),
            Purchase::class => route('purchases.show', $this->subject_id),
            PurchaseReceipt::class => route('purchase-receipts.show', $this->subject_id),
            StockOpname::class => route('stock-opnames.show', $this->subject_id),
            StockTransfer::class => route('stock-transfers.show', $this->subject_id),
            SaleReturn::class => route('returns.sales.show', $this->subject_id),
            PurchaseReturn::class => route('returns.purchases.show', $this->subject_id),
            CashShift::class => route('cash-shifts.show', $this->subject_id),
            Voucher::class => route('vouchers.show', $this->subject_id),
            Customer::class => route('customers.index'),
            Supplier::class => route('suppliers.index'),
            Branch::class => route('branches.index'),
            User::class => route('users.index'),
            Role::class => route('roles.index'),
            default => null,
        };
    }
}

