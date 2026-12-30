<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->string('category', 100)->nullable();
            $table->unsignedInteger('total_qty')->default(0);
            $table->unsignedInteger('available_qty')->default(0);
            $table->unsignedInteger('rented_qty')->default(0);
            $table->unsignedInteger('damaged_qty')->default(0);
            $table->decimal('daily_rate', 15, 2)->default(0);
            $table->decimal('replacement_fee', 15, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'rental_items_branch_code_unique');
        });

        Schema::create('rental_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->decimal('material_total', 15, 2)->default(0);
            $table->decimal('rental_fee', 15, 2)->default(0);
            $table->decimal('service_fee', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->decimal('default_deposit', 15, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'code'], 'rental_packages_branch_code_unique');
        });

        Schema::create('rental_package_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_package_id')->constrained('rental_packages')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('qty', 15, 3)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('rental_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_package_id')->constrained('rental_packages')->cascadeOnDelete();
            $table->foreignId('rental_item_id')->constrained('rental_items')->cascadeOnDelete();
            $table->unsignedInteger('qty')->default(1);
            $table->timestamps();
        });

        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('rental_number', 50)->unique();
            $table->string('type', 25)->default('equipment_only'); // equipment_only, package
            $table->foreignId('rental_package_id')->nullable()->constrained('rental_packages')->nullOnDelete();
            $table->string('package_name', 150)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name', 150);
            $table->string('customer_phone', 50)->nullable();
            $table->text('event_address')->nullable();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('cash_shift_id')->nullable()->constrained('cash_shifts')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('rental_date');
            $table->dateTime('due_date');
            $table->dateTime('returned_at')->nullable();
            $table->unsignedInteger('duration_days')->default(1);
            $table->decimal('material_total', 15, 2)->default(0);
            $table->decimal('rental_fee_total', 15, 2)->default(0);
            $table->decimal('service_fee_total', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('deposit_amount', 15, 2)->default(0);
            $table->string('deposit_status', 20)->default('none'); // none, held, returned, forfeited
            $table->decimal('late_fee', 15, 2)->default(0);
            $table->decimal('damage_fee', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('payment_method', 30)->default('cash');
            $table->string('payment_status', 20)->default('paid'); // paid, partial, unpaid
            $table->string('status', 20)->default('active'); // active, returned, cancelled
            $table->text('notes')->nullable();
            $table->text('return_notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'rental_date']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('rental_equipment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained('rentals')->cascadeOnDelete();
            $table->foreignId('rental_item_id')->nullable()->constrained('rental_items')->nullOnDelete();
            $table->string('item_name', 150);
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('unit_rate', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->unsignedInteger('returned_good_qty')->default(0);
            $table->unsignedInteger('returned_damaged_qty')->default(0);
            $table->unsignedInteger('returned_lost_qty')->default(0);
            $table->string('condition_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_material_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained('rentals')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name', 150);
            $table->string('unit_name', 50)->nullable();
            $table->decimal('qty', 15, 3)->default(1);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_material_lines');
        Schema::dropIfExists('rental_equipment_lines');
        Schema::dropIfExists('rentals');
        Schema::dropIfExists('rental_package_items');
        Schema::dropIfExists('rental_package_materials');
        Schema::dropIfExists('rental_packages');
        Schema::dropIfExists('rental_items');
    }
};
