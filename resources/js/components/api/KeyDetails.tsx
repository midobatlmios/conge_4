import { formatDate } from '@/components/employees/personal-data';
import { Badge } from '@/components/ui/badge';
import { intlLocale, t } from '@/lib/i18n';
import { ReactNode } from 'react';
import { ApiKey, Permission } from './types';

const dateTime = (iso: string) => new Date(iso).toLocaleString(intlLocale(), { dateStyle: 'medium', timeStyle: 'short' });

const STATES: Record<ApiKey['state'], { label: string; variant: 'secondary' | 'destructive' | 'outline' }> = {
    active: { label: 'Active', variant: 'secondary' },
    expired: { label: 'Expirée', variant: 'destructive' },
    revoked: { label: 'Retirée', variant: 'outline' },
};

/** A connected program: what for, what it reads, until when, and what it did lately. */
export default function KeyDetails({
    apiKey,
    permissions,
    days,
    actions,
}: {
    apiKey: ApiKey;
    permissions: Permission[];
    /** Calls are counted over this many days. */
    days: number;
    actions?: ReactNode;
}) {
    const state = STATES[apiKey.state];
    const by = (date: string, name: string | null) => (name ? t(':date par :name', { date: formatDate(date), name }) : formatDate(date));
    const rows: [string, ReactNode][] = [
        [
            t('Peut lire'),
            permissions
                .filter(({ value }) => apiKey.permissions.includes(value))
                .map(({ label }) => t(label))
                .join(', '),
        ],
        [
            t('Dernier jour de la clé'),
            <>
                {formatDate(apiKey.expires_on)}
                {apiKey.days_left !== null && (
                    <strong className="ms-2 font-medium text-amber-800 dark:text-amber-300">
                        {apiKey.days_left === 0 ? t('Expire ce soir') : t('Expire dans :n jour(s)', { n: apiKey.days_left })}
                    </strong>
                )}
            </>,
        ],
        [
            t('Dernière lecture'),
            apiKey.last_used_at === null ? (
                t('Aucune')
            ) : (
                <>
                    {dateTime(apiKey.last_used_at)}
                    {apiKey.last_ip && (
                        <span dir="ltr" className="text-muted-foreground ms-2">
                            {apiKey.last_ip}
                        </span>
                    )}
                </>
            ),
        ],
        [
            t('Appels en :days jours', { days }),
            apiKey.failed > 0 ? t(':calls, dont :failed en erreur', { calls: apiKey.calls, failed: apiKey.failed }) : apiKey.calls,
        ],
        [
            t('Début de la clé'),
            <code key="start" dir="ltr">
                {apiKey.start}…
            </code>,
        ],
        [t('Créée le'), by(apiKey.created_at, apiKey.created_by)],
    ];
    if (apiKey.provider) rows.unshift([t('Prestataire'), apiKey.provider]);
    if (apiKey.cndp_authorised_on) rows.push([t('Autorisation de la CNDP'), formatDate(apiKey.cndp_authorised_on)]);
    if (apiKey.revoked_at) rows.push([t('Retirée le'), by(apiKey.revoked_at, apiKey.revoked_by)]);

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <h3 className="flex flex-wrap items-center gap-2 font-medium break-words">
                        {apiKey.name} <Badge variant={state.variant}>{t(state.label)}</Badge>
                    </h3>
                    <p className="text-muted-foreground text-sm break-words">{apiKey.purpose}</p>
                </div>
                {actions && <div className="flex gap-2 print:hidden">{actions}</div>}
            </div>
            {apiKey.state === 'expired' && (
                <p className="text-sm">{t('Ce logiciel ne peut plus rien lire. Pour le remettre en marche, choisissez une nouvelle date de fin.')}</p>
            )}
            <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                {rows.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}
