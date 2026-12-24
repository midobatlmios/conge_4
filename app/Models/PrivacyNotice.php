<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the company's data protection notice, as it was shown
 * (App\Services\PrivacyNotices writes them). Never edited: a change is a new
 * version. must_accept: everyone had to read it again.
 *
 * @property int $number
 * @property list<array{title: string, blocks: list<array{text?: string, items?: list<string>}>}> $content
 * @property string $substance
 * @property bool $must_accept
 * @property \Illuminate\Support\Carbon $created_at
 */
class PrivacyNotice extends Model
{
    use BelongsToCompany;

    protected $fillable = ['number', 'content', 'substance', 'must_accept'];

    /** @var array<string, string> */
    protected $casts = ['number' => 'integer', 'content' => 'array', 'must_accept' => 'boolean'];
}
