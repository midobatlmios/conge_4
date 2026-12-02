<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.35: a platform admin marks an invoice paid (simulated
 * billing: the money arrives outside the app). An invoice still unpaid
 * billing.read_only_after_days after it is due puts the company's space in
 * read-only until it is paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('paid_on')->nullable()->after('due_on');
            // virement | cheque | especes | carte | autre (Invoice::METHODS).
            $table->string('payment_method', 20)->nullable()->after('paid_on');
            $table->string('payment_reference')->nullable()->after('payment_method');
            // The platform admin who recorded it (a name: platform admins live outside the companies).
            $table->string('paid_recorded_by')->nullable()->after('payment_reference');
            $table->index(['company_id', 'paid_on', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'paid_on', 'due_on']);
            $table->dropColumn(['paid_on', 'payment_method', 'payment_reference', 'paid_recorded_by']);
        });
    }
};
