<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each move of a candidate between stages (roadmap 10.6), for the recruitment
 * funnel's conversion and time between stages. Existing candidates get what
 * is known: they applied (new) on created_at, and reached their current stage
 * on stage_changed_at; the stages in between were not recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained()->cascadeOnDelete();
            // null: the application itself, or a stage not recorded (before this table).
            $table->string('from_stage', 20)->nullable();
            $table->string('to_stage', 20);
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['candidate_id', 'changed_at']);
        });

        $now = now();
        DB::table('candidates')->orderBy('id')->each(function (object $candidate) use ($now) {
            $rows = [['from_stage' => null, 'to_stage' => 'new', 'changed_at' => $candidate->created_at ?? $now]];
            if ($candidate->stage !== 'new') {
                $rows[] = ['from_stage' => null, 'to_stage' => $candidate->stage, 'changed_at' => $candidate->stage_changed_at ?? $candidate->updated_at ?? $now];
            }
            $companyId = DB::table('job_offers')->where('id', $candidate->job_offer_id)->value('company_id');
            DB::table('candidate_stage_changes')->insert(array_map(fn (array $row) => $row + [
                'company_id' => $companyId, 'candidate_id' => $candidate->id, 'created_at' => $now, 'updated_at' => $now,
            ], $rows));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('candidate_stage_changes');
    }
};
