<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table) {
            $table->string('payment_proof')->nullable()->after('notes');
            $table->string('payment_proof_name')->nullable()->after('payment_proof');
        });
    }

    public function down(): void
    {
        Schema::table('receivable_payments', function (Blueprint $table) {
            $table->dropColumn(['payment_proof', 'payment_proof_name']);
        });
    }
};
