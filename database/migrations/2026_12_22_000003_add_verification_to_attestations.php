<?php

use App\Models\Attestation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public check of an attestation: the code in its QR code, and who revoked it,
 * when and why. Attestations already issued get a code too, so downloading
 * them again prints the QR code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->string('verification_code', 16)->nullable()->unique()->after('number');
            $table->timestamp('revoked_at')->nullable()->after('refusal_reason');
            $table->foreignId('revoked_by')->nullable()->after('revoked_at')->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 255)->nullable()->after('revoked_by');
        });

        // Every company's: read from the table, without the company filter.
        DB::table('attestations')->where('status', 'delivree')->orderBy('id')->select('id')->eachById(
            fn (object $row) => DB::table('attestations')->where('id', $row->id)->update(['verification_code' => Attestation::newVerificationCode()]),
        );
    }

    public function down(): void
    {
        Schema::table('attestations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revoked_by');
            $table->dropUnique(['verification_code']);
            $table->dropColumn(['verification_code', 'revoked_at', 'revocation_reason']);
        });
    }
};
