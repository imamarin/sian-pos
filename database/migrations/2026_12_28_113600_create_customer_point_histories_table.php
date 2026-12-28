<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_point_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->nullOnDelete();
            $table->foreignId('sale_return_id')->nullable()->constrained('sale_returns')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20)->default('earned'); // earned, returned, adjustment
            $table->integer('points'); // + for earned, - for returned
            $table->integer('balance_before')->default(0);
            $table->integer('balance_after')->default(0);
            $table->string('basis_mode', 20)->nullable(); // amount, qty, combined
            $table->decimal('basis_amount', 15, 2)->default(0);
            $table->decimal('basis_qty', 15, 3)->default(0);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'created_at']);
            $table->index(['sale_id', 'type']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_point_histories');
    }
};
