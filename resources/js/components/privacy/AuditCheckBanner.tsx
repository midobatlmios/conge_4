import { intlLocale, t } from '@/lib/i18n';
import { ShieldAlert, ShieldCheck } from 'lucide-react';

export type AuditCheck = {
    intact: boolean;
    /** Entries checked; when broken, those that hold before the break. */
    count: number;
    reason: 'changed' | 'missing' | 'cut' | 'added' | 'end_changed' | null;
    brokenNumber: number | null;
    brokenAt: string | null;
    /** Entries that already existed when the log was sealed. */
    sealedCount: number;
    startedAt: string | null;
};

const REASONS: Record<NonNullable<AuditCheck['reason']>, string> = {
    changed: 'Cette entrée a été modifiée en dehors de l’application.',
    missing: 'Cette entrée a été supprimée.',
    cut: 'Les dernières entrées du journal ont été supprimées à partir de celle-ci.',
    added: 'Cette entrée a été ajoutée en dehors de l’application.',
    end_changed: 'La fin du journal a été modifiée en dehors de l’application.',
};

/** Whether the access log is as the app wrote it; undefined while it is being checked. */
export default function AuditCheckBanner({ check }: { check?: AuditCheck }) {
    if (!check) {
        return (
            <div role="status" className="text-muted-foreground rounded-lg border px-4 py-3 text-sm">
                {t('Vérification du journal…')}
            </div>
        );
    }

    const date = (value: string) => new Date(value).toLocaleString(intlLocale());

    if (!check.intact) {
        return (
            <div
                role="alert"
                className="flex gap-3 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-100"
            >
                <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0" aria-hidden />
                <div>
                    <p className="font-semibold">{t('Journal rompu à l’entrée n° :number', { number: check.brokenNumber })}</p>
                    <p>
                        {check.reason && t(REASONS[check.reason])} {check.brokenAt && t('Date inscrite : :date.', { date: date(check.brokenAt) })}
                    </p>
                    <p>{t('Les entrées qui la précèdent sont intactes ; ne vous fiez pas aux suivantes. Contactez le support de la plateforme.')}</p>
                </div>
            </div>
        );
    }

    return (
        <div
            role="status"
            className="flex gap-3 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-sm text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-100"
        >
            <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0" aria-hidden />
            <div>
                <p className="font-semibold">{t('Journal intact')}</p>
                <p>
                    {t('Entrées vérifiées : :count. Aucune n’a été modifiée, supprimée ou ajoutée en dehors de l’application.', {
                        count: check.count,
                    })}
                </p>
                {check.sealedCount > 0 && check.startedAt && (
                    <p>
                        {t('Les entrées 1 à :count existaient avant le scellement du journal : elles sont garanties depuis le :date.', {
                            count: check.sealedCount,
                            date: date(check.startedAt),
                        })}
                    </p>
                )}
            </div>
        </div>
    );
}
