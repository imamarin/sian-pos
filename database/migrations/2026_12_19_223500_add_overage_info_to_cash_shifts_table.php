<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->string('overage_reason', 120)->nullable()->after('notes');
            $table->string('overage_notes', 500)->nullable()->after('overage_reason');
            $table->dateTime('overage_acknowledged_at')->nullable()->after('overage_notes');
            $table->foreignId('overage_acknowledged_by')->nullable()->after('overage_acknowledged_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('overage_acknowledged_by');
            $table->dropColumn(['overage_reason', 'overage_notes', 'overage_acknowledged_at']);
        });
    }
};
