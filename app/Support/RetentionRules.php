<?php

namespace App\Support;

use App\Enums\DocumentCategory;
use App\Models\Company;

/**
 * How long the current company keeps personal data (loi 09-08): what it
 * changed (companies.retention_settings) over config conge.retention. Always
 * read from here, never from the config.
 *
 * No text sets these periods: the CNDP only asks for "no longer than needed"
 * (délibération n° 298-AU-2014, art. 6). The limits below are ours.
 */
class RetentionRules
{
    /**
     * In years, lowest and highest. Identity stays at least 10 years because
     * payslips are accounting documents; candidates agreed to 2 at most.
     */
    public const LIMITS = [
        'medical_certificates_years' => [1, 5],
        'personal_data_years' => [1, 10],
        'anonymize_after_years' => [10, 30],
        'candidates_years' => [1, 2],
    ];

    /** @return array{medical_certificates_years: int, personal_data_years: int, anonymize_after_years: int, candidates_years: int} */
    public static function all(?Company $company = null): array
    {
        $company ??= app(CurrentCompany::class)->has() ? app(CurrentCompany::class)->get() : null;
        $changed = (array) $company?->retention_settings;
        $years = fn (string $key): int => (int) ($changed[$key] ?? config("conge.retention.{$key}"));

        return [
            'medical_certificates_years' => $years('medical_certificates_years'),
            'personal_data_years' => $years('personal_data_years'),
            'anonymize_after_years' => $years('anonymize_after_years'),
            'candidates_years' => $years('candidates_years'),
        ];
    }

    /**
     * Types of folder documents deleted sooner than the rest of the folder,
     * in years after departure (retention_settings.documents). Never longer:
     * the folder goes as a whole after personal_data_years.
     *
     * @return array<string, int> By DocumentCategory value, only the shorter ones
     */
    public static function documents(?Company $company = null): array
    {
        $company ??= app(CurrentCompany::class)->has() ? app(CurrentCompany::class)->get() : null;
        $folder = self::all($company)['personal_data_years'];

        return array_filter(
            array_map(intval(...), (array) ($company?->retention_settings['documents'] ?? [])),
            fn (int $years, string $category) => $years >= 1 && $years < $folder && DocumentCategory::tryFrom($category) !== null,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** "CV : 1 an, Diplôme : 2 ans", or null when every type follows the folder. */
    public static function documentsText(?Company $company = null): ?string
    {
        $texts = [];
        foreach (self::documents($company) as $category => $years) {
            $texts[] = DocumentCategory::from($category)->label().' : '.self::years($years);
        }

        return $texts === [] ? null : implode(', ', $texts);
    }

    /** "1 an", "2 ans". */
    public static function years(int $years): string
    {
        return $years.($years > 1 ? ' ans' : ' an');
    }
}
