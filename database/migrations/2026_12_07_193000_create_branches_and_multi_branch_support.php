<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tabel Master Cabang
        if (!Schema::hasTable('branches')) {
            Schema::create('branches', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique()->index();
                $table->string('name', 150);
                $table->text('address')->nullable();
                $table->string('phone', 50)->nullable();
                $table->string('email', 100)->nullable();
                $table->text('receipt_footer')->nullable();
                $table->boolean('is_headquarters')->default(false);
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        // Seed Cabang Pusat (CBG-01) dari pengaturan toko eksisting
        $defaultBranchId = DB::table('branches')->where('is_headquarters', true)->value('id')
            ?? DB::table('branches')->orderBy('id')->value('id');

        if (!$defaultBranchId) {
            $settingsMap = Schema::hasTable('settings')
                ? DB::table('settings')->pluck('value', 'key')->toArray()
                : [];

            $defaultBranchId = DB::table('branches')->insertGetId([
                'code' => 'CBG-01',
                'name' => ($settingsMap['store_name'] ?? 'Toko Pusat') . ' (Pusat)',
                'address' => $settingsMap['store_address'] ?? 'Jl. Toko Pusat',
                'phone' => $settingsMap['store_phone'] ?? '-',
                'email' => $settingsMap['store_email'] ?? null,
                'receipt_footer' => $settingsMap['receipt_footer'] ?? 'Terima kasih atas kunjungan Anda!',
                'is_headquarters' => true,
                'status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 2. Tambahkan kolom branch_id pada tabel-tabel operasional per cabang
        $branchTables = [
            'users',
            'products',
            'sales',
            'sale_returns',
            'cash_shifts',
            'cash_transactions',
            'stock_movements',
            'stock_opnames',
            'purchase_receipts',
            'purchase_returns',
            'receivable_payments',
        ];

        foreach ($branchTables as $tbl) {
            if (Schema::hasTable($tbl) && !Schema::hasColumn($tbl, 'branch_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
                });
            }
        }

        // Backfill data lama ke Cabang Pusat (kecuali users super-admin & owner agar bisa akses lintas cabang)
        foreach ($branchTables as $tbl) {
            if (!Schema::hasTable($tbl) || !Schema::hasColumn($tbl, 'branch_id')) {
                continue;
            }

            if ($tbl === 'users') {
                $globalRoleIds = Schema::hasTable('roles')
                    ? DB::table('roles')->whereIn('slug', ['super-admin', 'owner'])->pluck('id')->toArray()
                    : [];

                $userQuery = DB::table('users')->whereNull('branch_id');
                if (!empty($globalRoleIds)) {
                    $userQuery->whereNotIn('role_id', $globalRoleIds);
                }
                $userQuery->update(['branch_id' => $defaultBranchId]);
            } else {
                DB::table($tbl)->whereNull('branch_id')->update(['branch_id' => $defaultBranchId]);
            }
        }

        // 3. Ubah unique constraint sku & barcode di tabel products menjadi per cabang (branch_id, sku) & (branch_id, barcode)
        if (Schema::hasTable('products')) {
            try {
                Schema::table('products', function (Blueprint $table) {
                    $table->dropUnique('products_sku_unique');
                });
            } catch (\Throwable $e) {
                // ignore if already dropped
            }

            try {
                Schema::table('products', function (Blueprint $table) {
                    $table->dropUnique('products_barcode_unique');
                });
            } catch (\Throwable $e) {
                // ignore if already dropped
            }

            try {
                Schema::table('products', function (Blueprint $table) {
                    $table->unique(['branch_id', 'sku'], 'products_branch_sku_unique');
                    $table->unique(['branch_id', 'barcode'], 'products_branch_barcode_unique');
                });
            } catch (\Throwable $e) {
                // ignore if already exists
            }
        }

        // 4. Tabel Transfer Stok Antar Cabang
        if (!Schema::hasTable('stock_transfers')) {
            Schema::create('stock_transfers', function (Blueprint $table) {
                $table->id();
                $table->string('transfer_number', 50)->unique()->index();
                $table->foreignId('from_branch_id')->constrained('branches')->onDelete('restrict');
                $table->foreignId('to_branch_id')->constrained('branches')->onDelete('restrict');
                $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
                $table->dateTime('transfer_date');
                $table->string('status', 20)->default('completed');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stock_transfer_details')) {
            Schema::create('stock_transfer_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->onDelete('cascade');
                $table->foreignId('source_product_id')->constrained('products')->onDelete('restrict');
                $table->foreignId('target_product_id')->constrained('products')->onDelete('restrict');
                $table->decimal('qty', 15, 3)->default(0);
                $table->decimal('cost_price', 15, 2)->default(0);
                $table->string('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_details');
        Schema::dropIfExists('stock_transfers');

        $branchTables = [
            'receivable_payments',
            'purchase_returns',
            'purchase_receipts',
            'stock_opnames',
            'stock_movements',
            'cash_transactions',
            'cash_shifts',
            'sale_returns',
            'sales',
            'products',
            'users',
        ];

        foreach ($branchTables as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'branch_id')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('branch_id');
                });
            }
        }

        Schema::dropIfExists('branches');
    }
};

