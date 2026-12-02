<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.25: companies sign up themselves. Each one picks how it
 * pays (monthly or the whole year) and accepts the terms when it signs up.
 *
 * E-mail verification now applies (User implements MustVerifyEmail): only the
 * person who signs a company up has to verify; accounts made by HR, the import
 * or a hire are vouched for by HR. Existing accounts count as verified.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('billing_cycle', 10)->default('monthly')->after('status');
            $table->timestamp('terms_accepted_at')->nullable()->after('billing_cycle');
        });

        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['billing_cycle', 'terms_accepted_at']));
    }
};
