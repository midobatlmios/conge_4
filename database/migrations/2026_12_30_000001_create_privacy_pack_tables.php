<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Law 09-08 pack (T4): the company's own retention periods and CNDP steps, the
 * versions of the notice with who accepted which, and the register of
 * processing activities. Deletes nothing: what older anonymizations left is
 * listed for the Administrateur (users.anonymized_version stays 0).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // Only the periods this company changed, and the day of each CNDP step.
            $table->json('retention_settings')->nullable();
            $table->json('cndp_steps')->nullable();
            // The oldest version of the notice that still counts as accepted.
            $table->unsignedInteger('privacy_notice_required')->default(1);
            // The app's own text (PrivacyNotices::TEXT_VERSION) the versions were last checked against.
            $table->unsignedInteger('privacy_text_version')->default(0);
        });

        Schema::table('users', function (Blueprint $table) {
            // The version accepted on privacy_acknowledged_at.
            $table->unsignedInteger('privacy_notice_number')->default(1);
            // Which DataRetention::ANONYMIZED_VERSION erased this person.
            $table->unsignedSmallInteger('anonymized_version')->default(0);
        });

        Schema::create('privacy_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            // The text as shown then, and whether everyone had to read it again.
            $table->json('content');
            $table->string('substance', 64);
            $table->boolean('must_accept');
            $table->timestamps();
            $table->unique(['company_id', 'number']);
        });

        Schema::create('privacy_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('notice_number');
            $table->timestamp('accepted_at');
            $table->unique(['user_id', 'notice_number']);
        });

        // Everyone who already accepted did so for version 1, the app's text until now.
        DB::table('privacy_acceptances')->insertUsing(
            ['company_id', 'user_id', 'notice_number', 'accepted_at'],
            DB::table('users')->whereNotNull('privacy_acknowledged_at')->select('company_id', 'id', DB::raw('1'), 'privacy_acknowledged_at'),
        );
        DB::table('companies')->whereIn('id', DB::table('privacy_acceptances')->select('company_id'))->update(['privacy_text_version' => 1]);

        Schema::create('processing_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Set on the ones the app proposes (ProcessingActivity::defaults()).
            $table->string('key', 30)->nullable();
            $table->string('name', 150);
            $table->text('purpose');
            $table->text('legal_basis');
            $table->text('people');
            $table->text('data');
            $table->text('recipients');
            // Null: written from the company's retention periods.
            $table->text('retention')->nullable();
            $table->text('security');
            $table->text('transfers')->nullable();
            $table->boolean('sensitive')->default(false);
            $table->string('cndp_number', 50)->nullable();
            $table->date('cndp_filed_on')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processing_activities');
        Schema::dropIfExists('privacy_acceptances');
        Schema::dropIfExists('privacy_notices');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['privacy_notice_number', 'anonymized_version']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['retention_settings', 'cndp_steps', 'privacy_notice_required', 'privacy_text_version']));
    }
};
