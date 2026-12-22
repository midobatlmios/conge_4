<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Training (roadmap 7.2): the yearly plan (trainings), its dated sessions with
 * participants, attendance, cost and the OFPPT / CSF refund, and the skills
 * matrix. A review's training needs point to the training that answers them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('employee_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->cascadeOnDelete();
            // 1 débutant … 4 expert (App\Enums\SkillLevel).
            $table->unsignedTinyInteger('level');
            $table->date('assessed_on');
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'skill_id']);
        });

        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('title', 150);
            $table->text('objective')->nullable();
            // Outside provider; empty = given in-house.
            $table->string('provider', 150)->nullable();
            // The skill it develops: levels reached are recorded with the attendance.
            $table->foreignId('skill_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('budget', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'year']);
        });

        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('hours', 6, 1);
            $table->string('location', 150)->nullable();
            $table->string('trainer', 150)->nullable();
            // What the session really costs; the budget is on the training.
            $table->decimal('cost', 12, 2)->default(0);
            // planned, done or cancelled.
            $table->string('status', 10)->default('planned');
            // OFPPT / CSF refund: none, to_file, filed, refunded or rejected.
            $table->string('refund_status', 10)->default('none');
            $table->string('refund_reference', 60)->nullable();
            $table->decimal('refund_expected', 12, 2)->nullable();
            $table->date('refund_filed_on')->nullable();
            $table->decimal('refund_received', 12, 2)->nullable();
            $table->date('refund_received_on')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'starts_on']);
        });

        Schema::create('training_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // registered, present or absent.
            $table->string('status', 10)->default('registered');
            $table->decimal('hours', 6, 1)->nullable();
            $table->unsignedTinyInteger('level_after')->nullable();
            $table->timestamps();

            $table->unique(['training_session_id', 'user_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('training_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropConstrainedForeignId('training_id'));
        Schema::dropIfExists('training_participants');
        Schema::dropIfExists('training_sessions');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('employee_skills');
        Schema::dropIfExists('skills');
    }
};
