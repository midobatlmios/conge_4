<?php

use App\Services\AuditChain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tamper-proof access log (T3): each entry carries its number in its company's
 * log, the previous entry's hash and its own (App\Services\AuditChain).
 * Existing entries are sealed here, in order: they are proven from today only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_data_accesses', function (Blueprint $table) {
            // An entry never changes, even when an account is deleted: the ids stay as written.
            $table->dropForeign(['actor_id']);
            $table->dropForeign(['subject_id']);
        });

        Schema::table('personal_data_accesses', function (Blueprint $table) {
            // Not TIMESTAMP: MySQL converts those to the session's time zone, which would change the hashed value.
            $table->dateTime('created_at')->useCurrent()->change();
            $table->unsignedBigInteger('number')->nullable()->after('company_id');
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
        });

        // The end of each company's chain: without it, removing the last entries would not show.
        Schema::create('audit_chains', function (Blueprint $table) {
            $table->foreignId('company_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->string('last_hash', 64)->nullable();
            // How many entries already existed when the chain was started.
            $table->unsignedBigInteger('sealed_count')->default(0);
            $table->dateTime('started_at');
            $table->string('seal', 64);
        });

        $chain = app(AuditChain::class);
        foreach (DB::table('personal_data_accesses')->distinct()->orderBy('company_id')->pluck('company_id') as $companyId) {
            $chain->sealExisting((int) $companyId);
        }

        Schema::table('personal_data_accesses', function (Blueprint $table) {
            $table->unsignedBigInteger('number')->nullable(false)->change();
            $table->string('hash', 64)->nullable(false)->change();
            $table->unique(['company_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_chains');

        Schema::table('personal_data_accesses', function (Blueprint $table) {
            // MySQL: the company's foreign key needs an index once the unique one is gone.
            if (DB::getDriverName() !== 'sqlite') {
                $table->index('company_id');
            }
            $table->dropUnique(['company_id', 'number']);
        });
        Schema::table('personal_data_accesses', function (Blueprint $table) {
            $table->dropColumn(['number', 'previous_hash', 'hash']);
            $table->timestamp('created_at')->useCurrent()->change();
        });

        foreach (['actor_id', 'subject_id'] as $column) {
            DB::table('personal_data_accesses')->whereNotNull($column)
                ->whereNotIn($column, DB::table('users')->select('id'))->update([$column => null]);
        }
        Schema::table('personal_data_accesses', function (Blueprint $table) {
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('subject_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
