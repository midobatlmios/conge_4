import { departure, TodayState } from '@/components/attendance/attendance';
import ShiftChip from '@/components/planning/ShiftChip';
import { Button } from '@/components/ui/button';
import { intlLocale, t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { Clock, LogIn, LogOut } from 'lucide-react';
import { useEffect, useState } from 'react';

/** "Pointer l'arrivée / le départ" on the employee dashboard. The server takes the time. */
export default function ClockCard({ state }: { state: TodayState }) {
    const [now, setNow] = useState(() => new Date());
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 30_000);
        return () => window.clearInterval(timer);
    }, []);

    if (!state.tracking) return null;

    const post = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const time = now.toLocaleTimeString(intlLocale(), { hour: '2-digit', minute: '2-digit' });

    const status = (() => {
        if (state.action === 'out') return t('Arrivée pointée à :time.', { time: state.clock_in });
        if (state.clock_in) return t('Arrivée à :in, départ à :out.', { in: state.clock_in, out: departure(state.clock_in, state.clock_out) });
        if (state.opens_at) return t('Vous pourrez pointer votre arrivée à partir de :time.', { time: state.opens_at });
        return state.working_day
            ? t("Vous n'avez pas encore pointé votre arrivée.")
            : t("Jour de repos : pointez seulement si vous travaillez aujourd'hui.");
    })();

    return (
        <section
            aria-label={t('Pointage')}
            className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div className="flex items-center gap-3">
                <Clock className="text-muted-foreground h-5 w-5 shrink-0" />
                <div>
                    <p className="font-semibold tabular-nums">
                        {t('Pointage ·')} {time}
                    </p>
                    <p className="text-muted-foreground text-sm">{status}</p>
                </div>
                {state.shift && <ShiftChip shift={state.shift} />}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {state.action === 'in' && (
                    <Button onClick={() => post('/pointage/arrivee')} disabled={busy}>
                        <LogIn className="me-2 h-4 w-4" /> {t("Pointer l'arrivée")}
                    </Button>
                )}
                {state.action === 'out' && (
                    <Button variant="outline" onClick={() => post('/pointage/depart')} disabled={busy}>
                        <LogOut className="me-2 h-4 w-4" /> {t('Pointer le départ')}
                    </Button>
                )}
                <Button variant="ghost" size="sm" asChild>
                    <Link href="/pointage">{t('Mes pointages')}</Link>
                </Button>
            </div>
        </section>
    );
}
