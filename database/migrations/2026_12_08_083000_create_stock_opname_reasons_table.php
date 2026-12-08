<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('stock_opname_reasons')) {
            Schema::create('stock_opname_reasons', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150)->unique();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        $defaults = [
            'Barang Rusak / Cacat',
            'Barang Hilang / Selisih Kurang',
            'Kadaluarsa (Expired)',
            'Salah Hitung / Kesalahan Input',
            'Pemakaian Operasional Toko',
            'Kelebihan Stok / Bonus Supplier',
            'Tertukar dengan Produk Lain',
        ];

        $now = now();
        foreach ($defaults as $name) {
            $exists = DB::table('stock_opname_reasons')->where('name', $name)->exists();
            if (!$exists) {
                DB::table('stock_opname_reasons')->insert([
                    'name' => $name,
                    'status' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_reasons');
    }
};

