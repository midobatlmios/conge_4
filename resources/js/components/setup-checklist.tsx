import { Button } from '@/components/ui/button';
import { useBrand } from '@/lib/brand';
import { useT } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, Circle } from 'lucide-react';

export interface SetupStep {
    key: 'brand' | 'departments' | 'schedule' | 'employees' | 'invitations';
    done: boolean;
    href: string;
}

const STEPS: Record<SetupStep['key'], { title: string; text: string }> = {
    brand: { title: 'Ajoutez votre logo et votre couleur', text: 'Ils apparaissent sur chaque page, attestation et bulletin.' },
    departments: { title: 'Créez vos départements', text: 'Pour ranger vos employés et filtrer les rapports.' },
    schedule: { title: 'Réglez vos horaires', text: 'Heures de travail, pause et date de début du pointage.' },
    employees: { title: 'Importez vos employés', text: 'Depuis Excel avec le modèle fourni, ou un par un.' },
    invitations: { title: 'Invitez-les', text: 'Chacun reçoit un lien pour choisir son mot de passe.' },
};

/** A new company's first steps (Admin and RH), ticked from the data; hidden once done or dismissed. */
export default function SetupChecklist({ steps }: { steps: SetupStep[] }) {
    const t = useT();
    const brand = useBrand();
    const done = steps.filter((s) => s.done).length;
    const next = steps.find((s) => !s.done)?.key;

    return (
        <section aria-labelledby="setup-title" className="border-sidebar-border/70 dark:border-sidebar-border rounded-xl border p-4 md:p-5">
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h2 id="setup-title" className="font-semibold">
                        {t('Premiers pas')}
                    </h2>
                    <p className="text-muted-foreground text-sm">{t(':done étapes sur :total faites', { done, total: steps.length })}</p>
                </div>
                <Button variant="ghost" size="sm" onClick={() => router.post(route('admin.setup.dismiss'), {}, { preserveScroll: true })}>
                    {t('Masquer')}
                </Button>
            </div>
            <div
                className="bg-muted mt-3 h-1.5 overflow-hidden rounded-full"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={steps.length}
                aria-valuenow={done}
                aria-label={t('Premiers pas')}
            >
                <div
                    className="h-full rounded-full transition-[width]"
                    style={{ width: `${(done / steps.length) * 100}%`, backgroundColor: brand.color }}
                />
            </div>
            <ol className="mt-4 grid gap-1">
                {steps.map((step) => {
                    const { title, text } = STEPS[step.key];
                    return (
                        <li key={step.key}>
                            <Link
                                href={step.href}
                                className={`hover:bg-muted/60 group flex items-center gap-3 rounded-lg p-2.5 transition-colors ${step.key === next ? 'bg-muted/40' : ''}`}
                            >
                                {step.done ? (
                                    <CheckCircle2 className="size-5 shrink-0 text-green-600 dark:text-green-400" aria-label={t('Fait')} />
                                ) : (
                                    <Circle className="text-muted-foreground size-5 shrink-0" aria-label={t('À faire')} />
                                )}
                                <span className="min-w-0 flex-1">
                                    <span className={`block text-sm font-medium ${step.done ? 'text-muted-foreground line-through' : ''}`}>
                                        {t(title)}
                                    </span>
                                    {!step.done && <span className="text-muted-foreground block text-xs">{t(text)}</span>}
                                </span>
                                {!step.done && (
                                    <ArrowRight className="text-muted-foreground size-4 shrink-0 transition-transform group-hover:translate-x-0.5 rtl:rotate-180 rtl:group-hover:-translate-x-0.5" />
                                )}
                            </Link>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}
