<?php

namespace App\Models;

use App\Enums\AttestationStatus;
use App\Enums\AttestationType;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An attestation (de travail, de salaire). Requested by the employee or
 * created by HR; once issued it has a number and a frozen snapshot of what the
 * PDF prints, so downloading it again later gives the same document. Its
 * verification code (in the PDF's QR code) opens the public check page; HR can
 * revoke it, and that page then says so.
 *
 * @property int $user_id
 * @property AttestationType $type
 * @property AttestationStatus $status
 * @property string|null $number
 * @property \Illuminate\Support\Carbon|null $issued_at
 * @property string|null $verification_code
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property array<string, mixed>|null $snapshot
 */
class Attestation extends Model
{
    use BelongsToCompany;

    /** No 0/o or 1/l/i: the code is also printed, to be typed by hand. */
    private const CODE_CHARACTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    private const CODE_LENGTH = 16;

    protected $fillable = ['user_id', 'type', 'purpose', 'status', 'requested_by', 'number', 'verification_code', 'issued_at', 'handled_by', 'refusal_reason', 'revoked_at', 'revoked_by', 'revocation_reason', 'snapshot'];

    // The snapshot holds the CIN and the salary: only the PDF route reads it.
    protected $hidden = ['snapshot'];

    /** @var array<string, string> */
    protected $casts = [
        'type' => AttestationType::class,
        'status' => AttestationStatus::class,
        'issued_at' => 'datetime',
        'revoked_at' => 'datetime',
        'snapshot' => 'encrypted:array',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /** A code nobody can guess: 31^16 possibilities. */
    public static function newVerificationCode(): string
    {
        return collect(range(1, self::CODE_LENGTH))
            ->map(fn () => self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)])
            ->implode('');
    }

    /** As stored, from a code typed with its dashes or in capitals. */
    public static function normalizeCode(string $typed): string
    {
        return strtolower(str_replace('-', '', $typed));
    }

    /** The public check page, on the company's subdomain; the code in groups of 4 (abcd-efgh-…). */
    public function verificationUrl(): string
    {
        return route('attestations.verify', implode('-', str_split((string) $this->verification_code, 4)));
    }

    /** "S. B." for Sara Bennani, from the name the document prints. */
    public function printedInitials(): string
    {
        return collect(preg_split('/[\s\-]+/u', $this->snapshot['employee']['name'] ?? '', -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)).'.')
            ->implode(' ');
    }

    /**
     * As the pages show it (no snapshot).
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'purpose' => $this->purpose,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'number' => $this->number,
            'requested_at' => $this->created_at->toDateString(),
            'requested_by_employee' => $this->requested_by === $this->user_id,
            'issued_at' => $this->issued_at?->toDateString(),
            'handled_by' => $this->handler?->name,
            'refusal_reason' => $this->refusal_reason,
            'revoked_at' => $this->revoked_at?->toDateString(),
            'revoked_by' => $this->revoker?->name,
            'revocation_reason' => $this->revocation_reason,
        ];
    }
}
