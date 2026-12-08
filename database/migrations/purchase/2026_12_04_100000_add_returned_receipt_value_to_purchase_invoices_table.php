<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->decimal('returned_receipt_value', 18, 2)->default(0)->after('refunded_amount');
            $table->decimal('returned_price_variance', 18, 2)->default(0)->after('returned_receipt_value');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropColumn(['returned_receipt_value', 'returned_price_variance']);
        });
    }
};
