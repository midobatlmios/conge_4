<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.36: the company's Administrateur closes its account. Its
 * data is deleted billing.closure_days later by `companies:delete-closed`
 * (until then it can cancel and export everything); the company row stays,
 * status "closed", for the platform's invoices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('closure_requested_at')->nullable()->after('support_access_until');
            // Who asked (a name: the account itself is deleted with the data).
            $table->string('closure_requested_by')->nullable()->after('closure_requested_at');
            $table->date('deletion_on')->nullable()->after('closure_requested_by');
            // The data was deleted.
            $table->timestamp('closed_at')->nullable()->after('deletion_on');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['closure_requested_at', 'closure_requested_by', 'deletion_on', 'closed_at']));
    }
};
