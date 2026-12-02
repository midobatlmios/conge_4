<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.29: when someone of the company last used its space
 * (updated at most every 15 minutes, ResolveCompanyFromHost), for the
 * platform's companies list. Only a date: no one's name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('last_active_at')->nullable()->after('setup_dismissed_at');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('last_active_at'));
    }
};
