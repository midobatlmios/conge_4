import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';

/** The public demo (9.5), shared by HandleInertiaRequests; null everywhere else. */
type Demo = { company: string; profiles: Record<string, string>; signup: string } | null;

/** The demo's people the visitor can be: plain links, each signs in again as that profile. */
export function DemoProfiles({ className = '' }: { className?: string }) {
    const demo = usePage<{ demo: Demo }>().props.demo;

    if (!demo) return null;

    return (
        <ul className={`flex flex-wrap items-center gap-2 ${className}`}>
            {Object.entries(demo.profiles).map(([profile, label]) => (
                <li key={profile}>
                    <a
                        href={`/essayer/${profile}`}
                        className="bg-background hover:border-foreground/30 inline-flex min-h-9 items-center rounded-md border px-3 text-sm font-medium transition-colors"
                    >
                        {t(label)}
                    </a>
                </li>
            ))}
        </ul>
    );
}

/** Inside the demo: it is fictitious and read-only, switch profile, or create a real space. ps-16: clear of the phone menu button. */
export default function DemoBanner() {
    const demo = usePage<{ demo: Demo }>().props.demo;

    if (!demo) return null;

    return (
        <div
            role="status"
            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-sky-100 py-2 ps-16 pe-4 text-sm text-sky-950 lg:ps-4 dark:bg-sky-950 dark:text-sky-100 print:hidden"
        >
            <span>{t('Démo de :company, entreprise fictive : rien n’est enregistré.', { company: demo.company })}</span>
            <span className="inline-flex flex-wrap items-center gap-x-3 gap-y-1">
                <span>{t('Voir en tant que :')}</span>
                {Object.entries(demo.profiles).map(([profile, label]) => (
                    <a key={profile} href={`/essayer/${profile}`} className="font-medium underline underline-offset-2">
                        {t(label)}
                    </a>
                ))}
            </span>
            <a href={demo.signup} className="font-semibold underline underline-offset-2">
                {t('Créer mon espace')}
            </a>
        </div>
    );
}
