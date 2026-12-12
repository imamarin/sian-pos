<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class BranchContext
{
    public const SESSION_KEY = 'active_branch_id';

    public static function canSwitchBranch(?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (!$user) {
            return false;
        }

        // Jika pengguna ditempatkan pada 1 cabang spesifik (bukan "Semua Cabang"),
        // maka aksesnya terkunci ke cabang penempatannya dan tidak bisa berpindah cabang.
        if (!is_null($user->branch_id)) {
            return false;
        }

        // Hanya pengguna dengan penempatan "Semua Cabang" (branch_id = null) yang memiliki hak akses
        // Super Admin / Owner / Admin / branches.manage yang boleh berpindah cabang.
        return $user->isSuperAdmin()
            || $user->hasRole('owner')
            || $user->hasRole('admin')
            || $user->hasPermission('branches.manage');
    }

    /**
     * Kembalikan branch_id aktif saat ini, atau NULL jika dalam mode "Semua Cabang (Konsolidasi)".
     */
    public static function currentBranchId(?User $user = null): ?int
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        $user = $user ?? Auth::user();
        $defaultBranch = Branch::ensureDefaultBranch();
        $defaultId = $defaultBranch?->id;

        if (!$user) {
            return $defaultId;
        }

        // Staf cabang yang terkunci ke 1 cabang
        if (!self::canSwitchBranch($user)) {
            return $user->branch_id ?: $defaultId;
        }

        // User lintas cabang (Super Admin / Owner): baca dari session
        if (session()->has(self::SESSION_KEY)) {
            $raw = session(self::SESSION_KEY);
            if ($raw === 'all' || $raw === null || $raw === '') {
                return null;
            }
            $id = (int) $raw;
            if ($id > 0 && Branch::where('id', $id)->exists()) {
                return $id;
            }
        }

        return $user->branch_id ?: $defaultId;
    }

    /**
     * Kembalikan branch_id konkret untuk operasi tulis (POS, Produk baru, Opname, Shift, Pengambilan Gudang).
     * Tidak pernah null selama tabel branches tersedia.
     */
    public static function operationalBranchId(?User $user = null): ?int
    {
        if (!Schema::hasTable('branches')) {
            return null;
        }

        $current = self::currentBranchId($user);
        if ($current !== null) {
            return $current;
        }

        $user = $user ?? Auth::user();
        if ($user && $user->branch_id) {
            return (int) $user->branch_id;
        }

        return Branch::ensureDefaultBranch()?->id;
    }

    public static function isAllBranchesMode(?User $user = null): bool
    {
        return self::canSwitchBranch($user) && self::currentBranchId($user) === null;
    }

    public static function currentBranch(?User $user = null): ?Branch
    {
        $id = self::currentBranchId($user);
        return $id ? Branch::find($id) : null;
    }

    public static function operationalBranch(?User $user = null): ?Branch
    {
        $id = self::operationalBranchId($user);
        return $id ? Branch::find($id) : null;
    }

    /**
     * Terapkan filter cabang ke Eloquent / Query Builder.
     */
    public static function applyScope($query, string $column = 'branch_id', ?User $user = null)
    {
        $branchId = self::currentBranchId($user);
        if ($branchId !== null) {
            $query->where($column, $branchId);
        }

        return $query;
    }

    /**
     * Ambil identitas toko/cabang untuk kop struk, PDF, dan Excel.
     */
    public static function storeProfile(?int $branchId = null): array
    {
        $branch = $branchId ? Branch::find($branchId) : self::currentBranch();

        if ($branch) {
            return [
                'store_name' => $branch->name,
                'store_address' => $branch->address ?: Setting::get('store_address', 'Jl. Contoh Toko'),
                'store_phone' => $branch->phone ?: Setting::get('store_phone', '-'),
                'store_email' => $branch->email ?: Setting::get('store_email', '-'),
                'receipt_footer' => $branch->receipt_footer ?: Setting::get('receipt_footer', 'Terima kasih atas kunjungan Anda!'),
                'branch_code' => $branch->code,
                'branch_name' => $branch->name,
            ];
        }

        return [
            'store_name' => Setting::get('store_name', 'Kasir POS') . (self::isAllBranchesMode() ? ' (Semua Cabang)' : ''),
            'store_address' => Setting::get('store_address', 'Jl. Contoh Toko'),
            'store_phone' => Setting::get('store_phone', '-'),
            'store_email' => Setting::get('store_email', '-'),
            'receipt_footer' => Setting::get('receipt_footer', 'Terima kasih atas kunjungan Anda!'),
            'branch_code' => 'ALL',
            'branch_name' => 'Semua Cabang (Konsolidasi)',
        ];
    }
}

