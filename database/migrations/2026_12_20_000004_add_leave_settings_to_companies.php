<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.9: each company may change its leave rules. Only the
 * changed rules are stored; the others keep the defaults of config/conge.php
 * (null: all defaults, which is company #1 today).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->json('leave_settings')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('leave_settings'));
    }
};
