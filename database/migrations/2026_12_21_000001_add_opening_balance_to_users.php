<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opening leave balance (9.6), for a company that starts using the app during
 * the year: the days carried in from last year and the days of this year
 * already taken before the switch, both for the year of the switch only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('opening_year')->nullable()->after('hire_date');
            $table->decimal('opening_carried_days', 4, 1)->default(0)->after('opening_year');
            $table->decimal('opening_taken_days', 4, 1)->default(0)->after('opening_carried_days');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['opening_year', 'opening_carried_days', 'opening_taken_days']);
        });
    }
};
