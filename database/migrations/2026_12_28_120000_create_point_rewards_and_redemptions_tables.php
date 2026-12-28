<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('name', 150);
            $table->unsignedInteger('points_required');
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('product_qty', 15, 3)->default(1);
            $table->unsignedInteger('quota_remaining')->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'points_required']);
        });

        Schema::create('point_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('redemption_number', 50)->unique();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('point_reward_id')->nullable()->constrained('point_rewards')->nullOnDelete();
            $table->string('reward_name', 150);
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('product_qty', 15, 3)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('points_used');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('redeemed_at');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'redeemed_at']);
        });

        Schema::table('customer_point_histories', function (Blueprint $table) {
            $table->foreignId('point_redemption_id')
                ->nullable()
                ->after('sale_return_id')
                ->constrained('point_redemptions')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_point_histories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('point_redemption_id');
        });
        Schema::dropIfExists('point_redemptions');
        Schema::dropIfExists('point_rewards');
    }
};
