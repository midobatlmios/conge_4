<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sign-in security: two-step sign-in per account, rules per company (App\Support\SecurityPolicy). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // The last code used: the same one never works twice.
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->timestamp('password_changed_at')->nullable();
        });

        // Their real age is unknown: they count from today, so turning the
        // expiry on doesn't lock everyone's password out at once.
        DB::table('users')->update(['password_changed_at' => now()]);

        Schema::table('companies', function (Blueprint $table) {
            $table->json('security_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step', 'password_changed_at',
        ]));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('security_settings'));
    }
};
