import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { intlLocale, t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { LifeBuoy } from 'lucide-react';
import { useState } from 'react';

export interface SupportAccess {
    /** Allowed until (ISO), or null. */
    until: string | null;
    days: number[];
    visits: { id: number; at: string; action: string; detail: string | null }[];
}

const dateTime = (iso: string) => new Date(iso).toLocaleString(intlLocale(), { dateStyle: 'medium', timeStyle: 'short' });

/** For the Administrateur (8.32): let the platform's support look at the space, read-only, for a few days; see its visits. */
export default function SupportAccessCard({ support }: { support: SupportAccess }) {
    const [days, setDays] = useState(support.days[0]);

    const allow = () => router.post(route('admin.privacy.support.allow'), { days }, { preserveScroll: true, onError: toastErrors });

    const revoke = async () => {
        const ok = await confirmAction({
            title: t("Retirer l'accès du support ?"),
            description: t('Une consultation en cours s’arrête tout de suite.'),
            confirmLabel: t('Retirer'),
        });
        if (ok) router.delete(route('admin.privacy.support.revoke'), { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card className="print:hidden">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <LifeBuoy className="h-5 w-5" aria-hidden />
                    {t('Accès du support de la plateforme')}
                </CardTitle>
                <CardDescription>
                    {t(
                        "Pour vous aider, le support peut consulter votre espace avec les droits de l'administrateur, en lecture seule (il ne peut rien modifier), une heure au plus par visite et seulement pendant la durée que vous choisissez. Chaque visite est inscrite au journal des accès.",
                    )}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {support.until ? (
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm font-medium">{t('Autorisé jusqu’au :date.', { date: dateTime(support.until) })}</p>
                        <Button variant="outline" onClick={revoke}>
                            {t("Retirer l'accès")}
                        </Button>
                    </div>
                ) : (
                    <div className="flex flex-wrap items-center gap-2">
                        <label htmlFor="support-days" className="text-sm">
                            {t('Autoriser pendant')}
                        </label>
                        <select
                            id="support-days"
                            className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                            value={days}
                            onChange={(e) => setDays(Number(e.target.value))}
                        >
                            {support.days.map((value) => (
                                <option key={value} value={value}>
                                    {value === 1 ? t('1 jour') : t(':n jours', { n: value })}
                                </option>
                            ))}
                        </select>
                        <Button onClick={allow}>{t('Autoriser')}</Button>
                    </div>
                )}

                <div>
                    <h3 className="mb-2 text-sm font-medium">{t('Dernières actions du support')}</h3>
                    {support.visits.length === 0 ? (
                        <p className="text-muted-foreground text-sm">{t('Aucune pour le moment.')}</p>
                    ) : (
                        <ul className="divide-y text-sm">
                            {support.visits.map((visit) => (
                                <li key={visit.id} className="flex flex-wrap justify-between gap-x-4 py-1.5">
                                    <span>
                                        {t(visit.action)}
                                        {visit.detail && <span className="text-muted-foreground"> — {visit.detail}</span>}
                                    </span>
                                    <span className="text-muted-foreground tabular-nums">{dateTime(visit.at)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <Link href="/admin/privacy/log?action=support_start" className="text-muted-foreground mt-2 inline-block text-sm hover:underline">
                        {t('Voir dans le journal des accès')}
                    </Link>
                </div>
            </CardContent>
        </Card>
    );
}
