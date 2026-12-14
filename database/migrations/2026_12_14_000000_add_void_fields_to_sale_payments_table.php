<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_payments', function (Blueprint $table) {
            // A voided payment row is kept for the audit trail but no longer counts:
            // SalePayment's global scope hides it from every report and balance.
            $table->timestamp('voided_at')->nullable()->after('balance_after');
            $table->foreignId('voided_by_id')->nullable()->after('voided_at')->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable()->after('voided_by_id');
        });

        Schema::table('void_requests', function (Blueprint $table) {
            // Set for type 'payment_void': one Settle Invoice payment to undo.
            $table->foreignId('sale_payment_id')->nullable()->after('sale_item_id')->constrained('sale_payments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('void_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_payment_id');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by_id');
            $table->dropColumn(['voided_at', 'void_reason']);
        });
    }
};
