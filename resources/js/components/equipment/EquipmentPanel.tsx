import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import HrFiles from '@/components/hr-files/HrFiles';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { Download, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Handover } from './equipment';
import ReturnForm from './ReturnForm';

/** An employee's equipment on their file: each handover, its papers, and taking items back. */
export default function EquipmentPanel({ employeeId, handovers, canEdit }: { employeeId: number; handovers: Handover[]; canEdit: boolean }) {
    const [returning, setReturning] = useState<number | null>(null);

    const remove = async (handover: Handover) => {
        const ok = await confirmAction({
            title: t('Supprimer cette remise ?'),
            description: t('À utiliser pour une erreur de saisie : le matériel redevient disponible.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/materiel/remises/${handover.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <div className="space-y-4 text-sm">
            {handovers.length === 0 && <p className="text-muted-foreground">{t('Aucun matériel remis.')}</p>}
            {handovers.map((handover) => {
                const anyReturned = handover.items.some((item) => item.returned_on);
                return (
                    <section key={handover.id} className="space-y-2 rounded-md border p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="font-semibold">{t('Remise du :date', { date: formatDate(handover.handed_on) })}</h3>
                            {canEdit && (
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="outline" size="sm" asChild>
                                        <a href={`/admin/materiel/remises/${handover.id}/bon`} target="_blank" rel="noreferrer">
                                            <Download className="me-2 h-4 w-4" /> {t('Bon de remise')}
                                        </a>
                                    </Button>
                                    {anyReturned ? (
                                        <Button variant="outline" size="sm" asChild>
                                            <a href={`/admin/materiel/remises/${handover.id}/restitution`} target="_blank" rel="noreferrer">
                                                <Download className="me-2 h-4 w-4" /> {t('Bon de restitution')}
                                            </a>
                                        </Button>
                                    ) : (
                                        <Button variant="ghost" size="icon" aria-label={t('Supprimer la remise')} onClick={() => remove(handover)}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                        {handover.notes && <p className="text-muted-foreground">{handover.notes}</p>}
                        <ul className="divide-y">
                            {handover.items.map((item) => (
                                <li key={item.id} className="space-y-2 py-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span>
                                            {item.label} <span className="text-muted-foreground">· {t(item.condition_out)}</span>
                                        </span>
                                        {item.returned_on ? (
                                            <span className={item.lost ? 'text-red-700 dark:text-red-400' : 'text-muted-foreground'}>
                                                {item.lost
                                                    ? t('Perdu, déclaré le :date', { date: formatDate(item.returned_on) })
                                                    : t('Rendu le :date (:condition)', {
                                                          date: formatDate(item.returned_on),
                                                          condition: t(item.condition_in ?? '').toLowerCase(),
                                                      })}
                                                {item.return_notes && ` · ${item.return_notes}`}
                                            </span>
                                        ) : (
                                            canEdit &&
                                            returning !== item.id && (
                                                <Button variant="outline" size="sm" onClick={() => setReturning(item.id)}>
                                                    {t('Enregistrer le retour')}
                                                </Button>
                                            )
                                        )}
                                    </div>
                                    {returning === item.id && <ReturnForm assignmentId={item.id} onDone={() => setReturning(null)} />}
                                </li>
                            ))}
                        </ul>
                        {canEdit && (
                            <HrFiles
                                files={handover.files}
                                uploadUrl={`/admin/materiel/remises/${handover.id}/fichiers`}
                                hint={t('Joindre le bon signé')}
                            />
                        )}
                    </section>
                );
            })}
            {canEdit && (
                <Button variant="outline" size="sm" asChild>
                    <Link href={`/admin/materiel?employe=${employeeId}`}>{t('Remettre du matériel')}</Link>
                </Button>
            )}
        </div>
    );
}
