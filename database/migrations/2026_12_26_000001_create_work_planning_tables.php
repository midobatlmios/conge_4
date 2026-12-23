<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shift planning (roadmap 7.10): the hours people work (shifts), the cycles
 * that repeat them over one or more weeks, the teams that follow a cycle, and
 * the days changed for one person.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Hours of a day, as HH:MM. An end at or before the start is on the next day.
        Schema::create('work_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('color', 20);
            $table->string('starts_at', 5);
            $table->string('ends_at', 5);
            $table->string('break_start', 5)->nullable();
            $table->string('break_end', 5)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('work_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // Whole weeks, from Monday to Sunday; otherwise a number of days that moves through the week.
            $table->boolean('weekly')->default(true);
            $table->json('days'); // a shift id, or null for a day off, per day of the cycle
            $table->boolean('works_holidays')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('work_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('work_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_on']);
        });

        // A cycle followed by a team (or by the whole company: no team) from a day on.
        Schema::create('work_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('work_cycle_id')->nullable()->constrained()->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // Which day of the cycle the first day is, counted from 0.
            $table->unsignedSmallInteger('first_day')->default(0);
            // The cycle and its hours as they were, by the day they apply from: a later
            // change of a shift or a cycle never rewrites the days already worked.
            $table->json('versions');
            $table->timestamps();

            $table->index(['company_id', 'starts_on']);
        });

        // One person's day that differs from their team's.
        Schema::create('shift_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('work_shift_id')->nullable()->constrained()->nullOnDelete();
            $table->json('shift')->nullable(); // its hours as they were; null: a day off
            $table->boolean('extra')->default(false); // on top of the usual week: paid as overtime
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'date']);
            $table->index(['company_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_changes');
        Schema::dropIfExists('work_periods');
        Schema::dropIfExists('work_team_members');
        Schema::dropIfExists('work_teams');
        Schema::dropIfExists('work_cycles');
        Schema::dropIfExists('work_shifts');
    }
};
