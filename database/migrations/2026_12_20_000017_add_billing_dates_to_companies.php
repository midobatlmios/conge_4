<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.27: the company's "Abonnement" page. A yearly company's
 * paid year starts on billing_year_starts_on (its anniversary renews it). A
 * change of billing cycle waits for the next renewal: next_billing_cycle from
 * next_billing_cycle_on (App\Services\Subscription).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->date('billing_year_starts_on')->nullable()->after('billing_cycle');
            $table->string('next_billing_cycle', 10)->nullable()->after('billing_year_starts_on');
            $table->date('next_billing_cycle_on')->nullable()->after('next_billing_cycle');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['billing_year_starts_on', 'next_billing_cycle', 'next_billing_cycle_on']));
    }
};
