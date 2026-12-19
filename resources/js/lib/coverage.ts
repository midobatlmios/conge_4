import { intlLocale, t } from '@/lib/i18n';

/**
 * A department that would go above the company's coverage threshold if a
 * waiting request were approved (App\Services\Analytics\TeamCoverage::warnings):
 * its worst day, with accepted leave and the request counted.
 */
export type CoverageWarning = {
    date: string;
    away: number;
    total: number;
    share: number;
    threshold: number;
    department: string | null;
};

/** "Le 12/03/2027, 3 personnes sur 8 (Logistique) seraient absentes (38 %), au-delà du seuil de 30 %." */
export function coverageWarningText(warning: CoverageWarning): string {
    const number = (value: number) => value.toLocaleString(intlLocale(), { maximumFractionDigits: 1 });

    return t('Le :date, :away personne(s) sur :total (:department) seraient absentes (:share %), au-delà du seuil de :threshold %.', {
        date: new Date(`${warning.date}T00:00:00`).toLocaleDateString(intlLocale()),
        away: number(warning.away),
        total: warning.total,
        department: warning.department ?? t('Sans département'),
        share: number(warning.share),
        threshold: warning.threshold,
    });
}
