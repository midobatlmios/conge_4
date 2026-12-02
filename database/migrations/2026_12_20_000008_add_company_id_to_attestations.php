<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.13: attestations belong to a company (all of today's to
 * company #1), and each company numbers its own (ATT-2026-0001 can exist once
 * per company).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nullable first, filled with company #1, then required.
        Schema::table('attestations', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('attestations')->update(['company_id' => 1]);
        Schema::table('attestations', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
            $table->dropUnique(['number']);
            $table->unique(['company_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'number']);
            $table->unique('number');
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
