<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.30: the platform suspends a company (status "suspended"
 * since suspended_at), and counts its users' sign-ins (users.last_login_at,
 * shown to the platform as counts and dates, never who).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_login_at'));
    }
};
