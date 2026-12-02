<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.32: the company's Administrateur lets the platform's
 * support look at its space (read-only) until support_access_until. Who
 * allowed it, and each visit, are in the company's access log
 * (personal_data_accesses).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('support_access_until')->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('support_access_until'));
    }
};
