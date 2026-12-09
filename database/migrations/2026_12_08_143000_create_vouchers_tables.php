<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 60)->unique()->index();
                $table->string('name', 150);
                $table->string('batch_code', 50)->nullable()->index();
                $table->string('type', 20)->default('fixed'); // fixed, percentage, free_item
                $table->decimal('value', 15, 2)->default(0);
                $table->decimal('max_discount', 15, 2)->nullable();
                $table->integer('max_qty')->default(1);
                $table->decimal('min_purchase', 15, 2)->default(0);
                $table->string('scope_type', 20)->default('all'); // all, category, product
                $table->integer('usage_limit')->nullable();
                $table->integer('used_count')->default(0);
                $table->integer('per_customer_limit')->nullable();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->boolean('member_only')->default(false);
                $table->string('member_level', 50)->nullable();
                $table->dateTime('valid_from')->nullable();
                $table->dateTime('valid_until')->nullable();
                $table->boolean('status')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('voucher_targets')) {
            Schema::create('voucher_targets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('categories')->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('product_sku', 100)->nullable()->index();
                $table->string('product_name', 200)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('voucher_usages')) {
            Schema::create('voucher_usages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
                $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->dateTime('used_at');
                $table->timestamps();
            });
        }

        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (!Schema::hasColumn('sales', 'voucher_id')) {
                    $table->foreignId('voucher_id')->nullable()->after('discount_amount')->constrained('vouchers')->nullOnDelete();
                }
                if (!Schema::hasColumn('sales', 'voucher_code')) {
                    $table->string('voucher_code', 60)->nullable()->after('voucher_id');
                }
                if (!Schema::hasColumn('sales', 'voucher_discount')) {
                    $table->decimal('voucher_discount', 15, 2)->default(0)->after('voucher_code');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales')) {
            Schema::table('sales', function (Blueprint $table) {
                if (Schema::hasColumn('sales', 'voucher_id')) {
                    $table->dropConstrainedForeignId('voucher_id');
                }
                if (Schema::hasColumn('sales', 'voucher_code')) {
                    $table->dropColumn('voucher_code');
                }
                if (Schema::hasColumn('sales', 'voucher_discount')) {
                    $table->dropColumn('voucher_discount');
                }
            });
        }

        Schema::dropIfExists('voucher_usages');
        Schema::dropIfExists('voucher_targets');
        Schema::dropIfExists('vouchers');
    }
};

