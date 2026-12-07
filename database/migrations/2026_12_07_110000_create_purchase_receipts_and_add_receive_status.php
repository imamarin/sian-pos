<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            if (!Schema::hasColumn('purchases', 'receive_status')) {
                $table->string('receive_status', 20)->default('pending')->after('payment_status')->index(); // pending, partial, received
            }
        });

        Schema::table('purchase_details', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_details', 'received_qty')) {
                $table->integer('received_qty')->default(0)->after('qty');
            }
        });

        // Tandai seluruh PO lama yang sudah terlanjur langsung menambah stok sebagai 'received' agar tidak dobel stok
        DB::table('purchases')->update(['receive_status' => 'received']);
        DB::table('purchase_details')->update(['received_qty' => DB::raw('qty')]);

        if (!Schema::hasTable('purchase_receipts')) {
            Schema::create('purchase_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('receipt_number')->unique()->index();
                $table->foreignId('purchase_id')->constrained('purchases')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('restrict');
                $table->dateTime('receipt_date');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('purchase_receipt_details')) {
            Schema::create('purchase_receipt_details', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_receipt_id')->constrained('purchase_receipts')->onDelete('cascade');
                $table->foreignId('purchase_detail_id')->constrained('purchase_details')->onDelete('cascade');
                $table->foreignId('product_id')->constrained('products')->onDelete('restrict');
                $table->integer('qty_received')->default(0);
                $table->decimal('cost_price', 15, 2)->default(0);
                $table->string('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipt_details');
        Schema::dropIfExists('purchase_receipts');

        Schema::table('purchase_details', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_details', 'received_qty')) {
                $table->dropColumn('received_qty');
            }
        });

        Schema::table('purchases', function (Blueprint $table) {
            if (Schema::hasColumn('purchases', 'receive_status')) {
                $table->dropColumn('receive_status');
            }
        });
    }
};

