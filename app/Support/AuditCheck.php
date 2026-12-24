<?php

namespace App\Support;

/** What checking a company's access log found (App\Services\AuditChain::check()). */
final readonly class AuditCheck
{
    /** An entry's content no longer matches its hash. */
    public const CHANGED = 'changed';

    /** An entry is gone from the middle (or the start) of the log. */
    public const MISSING = 'missing';

    /** The last entries were removed. */
    public const CUT = 'cut';

    /** An entry was added outside the app. */
    public const ADDED = 'added';

    /** Every entry holds, but the record of the log's end was changed. */
    public const END_CHANGED = 'end_changed';

    private const REASONS = [
        self::CHANGED => 'entrée modifiée',
        self::MISSING => 'entrée supprimée',
        self::CUT => 'dernières entrées supprimées',
        self::ADDED => 'entrée ajoutée hors de l\'application',
        self::END_CHANGED => 'fin du journal modifiée',
    ];

    public function __construct(
        /** Entries read; when the log is broken, those that hold before the break. */
        public int $count,
        public ?string $lastHash = null,
        /** When the chain was started, and how many entries existed before (UTC). */
        public ?string $startedAt = null,
        public int $sealedCount = 0,
        public ?string $reason = null,
        public ?int $brokenNumber = null,
        public ?string $brokenAt = null,
    ) {}

    public function intact(): bool
    {
        return $this->reason === null;
    }

    /** In French, for the command and the Excel file (the page writes its own, translated). */
    public function message(): string
    {
        if ($this->intact()) {
            return "Journal intact : {$this->count} entrée(s) vérifiée(s)";
        }

        return "Journal rompu à l'entrée n° {$this->brokenNumber} : ".self::REASONS[$this->reason];
    }
}
