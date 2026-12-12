<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'group',
    ];

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }

    /**
     * Daftar grup modul permission beserta label dan ikonnya.
     */
    public static function groupLabels(): array
    {
        return [
            'pos' => ['label' => 'Kasir & Penjualan (POS)', 'icon' => 'bi-calculator'],
            'inventory' => ['label' => 'Inventori & Stok Barang', 'icon' => 'bi-box-seam'],
            'purchase' => ['label' => 'Pembelian (PO) & Supplier', 'icon' => 'bi-bag-check'],
            'customer' => ['label' => 'Pelanggan, Piutang & Retur', 'icon' => 'bi-people'],
            'reports' => ['label' => 'Laporan & Audit Keuangan', 'icon' => 'bi-graph-up-arrow'],
            'settings' => ['label' => 'Sistem & Pengaturan', 'icon' => 'bi-gear'],
        ];
    }

    /**
     * Katalog lengkap permission aplikasi.
     */
    public static function catalog(): array
    {
        return [
            // 1. Kasir & Penjualan (pos)
            ['name' => 'Buka Terminal Kasir (POS) & Transaksi', 'slug' => 'pos.access', 'group' => 'pos'],
            ['name' => 'Kelola Shift Kasir & Kas Laci', 'slug' => 'shifts.manage', 'group' => 'pos'],
            ['name' => 'Lihat Riwayat Penjualan & Cetak Struk/PDF', 'slug' => 'sales.view', 'group' => 'pos'],
            ['name' => 'Kelola Voucher, Promo & Cetak Kupon Barcode', 'slug' => 'vouchers.manage', 'group' => 'pos'],

            // 2. Inventori & Stok (inventory)
            ['name' => 'Lihat Data Produk & Cetak Barcode', 'slug' => 'products.view', 'group' => 'inventory'],
            ['name' => 'Kelola Produk, Kategori & Satuan', 'slug' => 'products.manage', 'group' => 'inventory'],
            ['name' => 'Manajemen Stok, Kartu Stok & Stok Opname', 'slug' => 'stocks.manage', 'group' => 'inventory'],
            ['name' => 'Transfer Stok Antar Cabang', 'slug' => 'transfers.manage', 'group' => 'inventory'],

            // 3. Pembelian & Supplier (purchase)
            ['name' => 'Kelola Pembelian Supplier (PO) & Data Supplier', 'slug' => 'purchases.manage', 'group' => 'purchase'],
            ['name' => 'Pengambilan Barang Gudang dari Owner (Masuk Stok)', 'slug' => 'purchases.receive', 'group' => 'purchase'],
            ['name' => 'Kelola & Bayar Hutang Supplier', 'slug' => 'payables.manage', 'group' => 'purchase'],

            // 4. Pelanggan, Piutang & Retur (customer)
            ['name' => 'Kelola Data Pelanggan / Member', 'slug' => 'customers.manage', 'group' => 'customer'],
            ['name' => 'Kelola & Terima Pembayaran Piutang Pelanggan', 'slug' => 'receivables.manage', 'group' => 'customer'],
            ['name' => 'Proses Retur & Tukar Barang Penjualan (Customer)', 'slug' => 'returns.sales', 'group' => 'customer'],
            ['name' => 'Proses Retur Pembelian ke Supplier', 'slug' => 'returns.purchases', 'group' => 'customer'],

            // 5. Laporan & Audit (reports)
            ['name' => 'Laporan Penjualan (Harian, Produk, Omset, Customer, Kasir)', 'slug' => 'reports.sales', 'group' => 'reports'],
            ['name' => 'Laporan Stok Barang, Penyusutan Stok & Pembelian', 'slug' => 'reports.inventory', 'group' => 'reports'],
            ['name' => 'Laporan Pendapatan, Keuangan Cash/TF & Laba Rugi', 'slug' => 'reports.finance', 'group' => 'reports'],

            // 6. Sistem & Pengaturan (settings)
            ['name' => 'Kelola Pengguna & Peran (Role / Hak Akses)', 'slug' => 'users.manage', 'group' => 'settings'],
            ['name' => 'Kelola Cabang & Akses Lintas Cabang', 'slug' => 'branches.manage', 'group' => 'settings'],
            ['name' => 'Kelola Pengaturan Toko & Alokasi Laba', 'slug' => 'settings.manage', 'group' => 'settings'],
            ['name' => 'Lihat & Audit Log Aktivitas Pengguna', 'slug' => 'logs.view', 'group' => 'settings'],
        ];
    }

    /**
     * Default permission slugs untuk role bawaan sistem.
     */
    public static function defaultRolePermissions(): array
    {
        return [
            'admin' => [
                'pos.access', 'shifts.manage', 'sales.view', 'vouchers.manage',
                'products.view', 'products.manage', 'stocks.manage', 'transfers.manage',
                'purchases.manage', 'purchases.receive', 'payables.manage',
                'customers.manage', 'receivables.manage', 'returns.sales', 'returns.purchases',
                'reports.sales', 'reports.inventory', 'reports.finance',
                'users.manage', 'branches.manage', 'settings.manage', 'logs.view',
            ],
            'kasir' => [
                'pos.access', 'shifts.manage', 'sales.view',
                'products.view',
                'customers.manage', 'receivables.manage', 'returns.sales',
            ],
            'gudang' => [
                'products.view', 'products.manage', 'stocks.manage', 'transfers.manage',
                'purchases.manage', 'purchases.receive', 'payables.manage',
                'returns.purchases',
                'reports.inventory',
            ],
            'owner' => [
                'sales.view', 'vouchers.manage', 'products.view',
                'purchases.manage', 'branches.manage', 'logs.view',
                'reports.sales', 'reports.inventory', 'reports.finance',
            ],
        ];
    }

    /**
     * Sinkronkan katalog permission ke database dan isi default permission untuk role bawaan yang baru diupgrade.
     */
    public static function ensureCatalogSeeded(): void
    {
        $catalog = self::catalog();
        $catalogSlugs = array_column($catalog, 'slug');

        $newlyCreatedSlugs = [];
        foreach ($catalog as $item) {
            $perm = self::where('slug', $item['slug'])->first();
            if (!$perm) {
                self::create($item);
                $newlyCreatedSlugs[] = $item['slug'];
            } else {
                $perm->update([
                    'name' => $item['name'],
                    'group' => $item['group'],
                ]);
            }
        }

        // Hapus permission lama yang sudah digantikan katalog baru
        self::whereNotIn('slug', $catalogSlugs)->delete();

        // Jika ada permission katalog baru yang baru saja dibuat, pasangkan default ke role bawaan
        if (!empty($newlyCreatedSlugs)) {
            $allPermsBySlug = self::pluck('id', 'slug');
            foreach (self::defaultRolePermissions() as $roleSlug => $permSlugs) {
                $role = Role::where('slug', $roleSlug)->first();
                if ($role) {
                    $idsToAttach = [];
                    foreach ($permSlugs as $pSlug) {
                        if (isset($allPermsBySlug[$pSlug])) {
                            $idsToAttach[] = $allPermsBySlug[$pSlug];
                        }
                    }
                    $role->permissions()->syncWithoutDetaching($idsToAttach);
                }
            }
        }
    }
}
