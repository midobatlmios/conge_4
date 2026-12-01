<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, step 2: every user belongs to a company — all of today's to
 * company #1. The e-mail stays unique across the whole platform.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nullable first, filled with company #1, then required.
        Schema::table('users', function (Blueprint $table) {
            // The foreign key also indexes the column.
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
        DB::table('users')->update(['company_id' => 1]);
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};
