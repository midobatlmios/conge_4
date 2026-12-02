<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.26: the welcome checklist on a new company's dashboard
 * (logo, departments, schedule, employees, invitations) can be dismissed.
 * Companies that existed before were set up long ago: never shown to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('setup_dismissed_at')->nullable()->after('terms_accepted_at');
        });

        DB::table('companies')->update(['setup_dismissed_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('setup_dismissed_at'));
    }
};
