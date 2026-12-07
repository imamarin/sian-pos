<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('member_levels')) {
            Schema::create('member_levels', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique()->index();
                $table->string('code_prefix', 20)->index();
                $table->string('badge_color', 30)->default('primary');
                $table->string('description')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('can_have_special_price')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'member_prices')) {
                $table->json('member_prices')->nullable()->after('price_platinum');
            }
        });

        // Seed default member levels
        $now = now();
        $defaults = [
            [
                'name' => 'Regular',
                'slug' => 'regular',
                'code_prefix' => 'REG',
                'badge_color' => 'secondary',
                'description' => 'Pelanggan umum / standar (menggunakan harga jual normal)',
                'is_default' => true,
                'can_have_special_price' => false,
                'sort_order' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Reseller',
                'slug' => 'reseller',
                'code_prefix' => 'RSL',
                'badge_color' => 'info',
                'description' => 'Mitra reseller dengan harga khusus reseller',
                'is_default' => false,
                'can_have_special_price' => true,
                'sort_order' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Dapur',
                'slug' => 'dapur',
                'code_prefix' => 'DPR',
                'badge_color' => 'warning',
                'description' => 'Mitra dapur dengan harga khusus dapur',
                'is_default' => false,
                'can_have_special_price' => true,
                'sort_order' => 3,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($defaults as $lvl) {
            if (!DB::table('member_levels')->where('slug', $lvl['slug'])->exists()) {
                DB::table('member_levels')->insert($lvl);
            }
        }

        // Normalize legacy customer member_level values & re-generate customer codes per level
        if (Schema::hasTable('customers')) {
            DB::table('customers')->where('member_level', 'silver')->update(['member_level' => 'reseller']);
            DB::table('customers')->whereIn('member_level', ['gold', 'platinum'])->update(['member_level' => 'dapur']);

            $prefixMap = DB::table('member_levels')->pluck('code_prefix', 'slug')->toArray();
            $counters = [];

            $customers = DB::table('customers')->orderBy('id')->get();
            foreach ($customers as $cust) {
                $slug = strtolower(trim((string) ($cust->member_level ?: 'regular')));
                $prefix = strtoupper($prefixMap[$slug] ?? 'REG');
                $counters[$prefix] = ($counters[$prefix] ?? 0) + 1;
                $newCode = $prefix . '-' . str_pad((string) $counters[$prefix], 3, '0', STR_PAD_LEFT);

                DB::table('customers')->where('id', $cust->id)->update([
                    'member_level' => $slug,
                    'code' => $newCode,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'member_prices')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('member_prices');
            });
        }

        Schema::dropIfExists('member_levels');
    }
};

