<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.19: reminder logs belong to the company of the person
 * reminded (all of today's to company #1).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nullable first, filled with company #1, then required.
        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('reminder_logs')->update(['company_id' => 1]);
        Schema::table('reminder_logs', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('reminder_logs', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};
