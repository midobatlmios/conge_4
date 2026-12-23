<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Occupational health (roadmap 7.7): medical visits (the fitness result only,
 * never a diagnosis) and workplace accidents with the dates that prove each
 * declaration was made in time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            // The appointment; done_on stays empty until the visit took place.
            $table->date('planned_on')->nullable();
            $table->date('done_on')->nullable();
            $table->string('doctor', 150)->nullable();
            $table->string('result', 20)->nullable();
            $table->text('restrictions')->nullable();
            $table->date('next_due_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'user_id']);
        });

        Schema::create('work_accidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->dateTime('occurred_at');
            $table->string('place', 200);
            $table->text('circumstances');
            $table->text('injuries')->nullable();
            $table->string('witnesses', 300)->nullable();
            // The day the employer was told: the insurer's deadline runs from there.
            $table->date('reported_on');
            $table->string('insurer', 150)->nullable();
            $table->date('insurer_declared_on')->nullable();
            $table->string('claim_number', 100)->nullable();
            $table->date('labour_declared_on')->nullable();
            $table->date('certificate_received_on')->nullable();
            $table->date('certificate_sent_on')->nullable();
            $table->date('stop_from')->nullable();
            $table->date('stop_to')->nullable();
            // Recovery, or the injury declared stable (consolidation).
            $table->date('healed_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_accidents');
        Schema::dropIfExists('medical_visits');
    }
};
