<?php

namespace Tests\Support;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A throwaway company-owned model, only for tests of the multi-company tools. */
class CompanyNote extends Model
{
    use BelongsToCompany;

    protected $fillable = ['body'];

    public static function createTable(): void
    {
        Schema::create('company_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('body');
            $table->timestamps();
        });
    }
}
