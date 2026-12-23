<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Disciplinary records (roadmap 7.5) and the files HR attaches to them, to an
 * equipment handover (7.6), a medical visit or a workplace accident (7.7):
 * signed copies and certificates, on the private disk, read by HR only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->morphs('attachable');
            $table->string('title', 150)->nullable();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('disciplinary_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('sanction', 20);
            // 1st, 2nd or 3rd reprimand within a year (art. 37); 1 for the other sanctions.
            $table->unsignedTinyInteger('reprimand_rank')->default(1);
            // The act, and the day the employer found out: the 8 days of art. 62 run from there.
            $table->date('facts_on');
            $table->date('noticed_on');
            $table->text('facts');
            // Convocation and hearing.
            $table->date('convoked_on')->nullable();
            $table->dateTime('hearing_at')->nullable();
            $table->string('hearing_place', 150)->nullable();
            $table->string('hearing_outcome', 10)->nullable();
            $table->date('hearing_held_on')->nullable();
            $table->string('staff_representative', 150)->nullable();
            $table->text('minutes')->nullable();
            $table->date('inspector_on')->nullable();
            // Written decision, then given to the employee within 48 hours (art. 63).
            $table->date('decided_on')->nullable();
            $table->text('grounds')->nullable();
            $table->date('suspension_from')->nullable();
            $table->date('suspension_to')->nullable();
            $table->date('notified_on')->nullable();
            $table->string('notified_by', 10)->nullable();
            $table->string('notification_reference', 100)->nullable();
            // Dropped without a sanction, or a sanction cancelled later.
            $table->date('closed_on')->nullable();
            $table->string('closed_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('disciplinary_cases');
        Schema::dropIfExists('hr_files');
    }
};
