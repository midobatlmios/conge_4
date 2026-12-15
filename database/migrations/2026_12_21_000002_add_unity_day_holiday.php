<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 31 October, « Fête de l'Unité », a paid public holiday since 2026: added to
 * every company that already has its holidays (new companies get it from
 * Holiday::NATIONAL). Stored like the other national ones: recurring, year 2000,
 * for all sites. Closed companies are left alone (their data is deleted).
 */
return new class extends Migration
{
    private const DATE = '2000-10-31';

    public function up(): void
    {
        $companies = DB::table('companies')
            ->where('status', '!=', 'closed')
            ->whereNotExists(fn ($q) => $q->from('holidays')
                ->whereColumn('holidays.company_id', 'companies.id')
                ->where('recurring', true)
                ->whereDate('date', self::DATE))
            ->pluck('id');

        DB::table('holidays')->insert($companies->map(fn (int $id) => [
            'company_id' => $id,
            'name' => "Fête de l'Unité",
            'date' => self::DATE,
            'recurring' => true,
            'site_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
    }

    public function down(): void
    {
        DB::table('holidays')->where('name', "Fête de l'Unité")->where('recurring', true)->whereDate('date', self::DATE)->delete();
    }
};
