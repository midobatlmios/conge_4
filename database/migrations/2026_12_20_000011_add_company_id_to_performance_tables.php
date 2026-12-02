<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-company, 8.16: review campaigns, reviews and objectives belong to a
 * company (all of today's to company #1). Each company runs its own campaign
 * per year.
 */
return new class extends Migration
{
    private const TABLES = ['review_campaigns', 'reviews', 'objectives'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            // Nullable first, filled with company #1, then required.
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
            DB::table($name)->update(['company_id' => 1]);
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('company_id')->nullable(false)->change();
            });
        }

        Schema::table('review_campaigns', function (Blueprint $table) {
            $table->dropUnique(['year']);
            $table->unique(['company_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::table('review_campaigns', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'year']);
            $table->unique('year');
        });
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
    }
};
