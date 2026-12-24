import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { CheckCircle2, Circle } from 'lucide-react';
import { FormEventHandler, ReactNode } from 'react';

export interface Steps {
    authorization_on: string | null;
    transfer_on: string | null;
    hosting: string | null;
}

interface StepsCardProps {
    steps: Steps;
    /** PrivacyNotices::HOSTING */
    hostings: Record<string, string>;
    cndpNumber: string | null;
    contact: string | null;
    allAccepted: boolean;
}

function Step({ done, children }: { done: boolean; children: ReactNode }) {
    return (
        <li className="flex items-start gap-2 text-sm">
            {done ? (
                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-green-700 dark:text-green-400" role="img" aria-label={t('Fait')} />
            ) : (
                <Circle className="text-muted-foreground mt-0.5 h-4 w-4 shrink-0" role="img" aria-label={t('À faire')} />
            )}
            <div className="flex-1 space-y-2">{children}</div>
        </li>
    );
}

/** The company's steps with the CNDP: each is ticked by its date (délibération n° 298-AU-2014). */
export default function StepsCard({ steps, hostings, cndpNumber, contact, allAccepted }: StepsCardProps) {
    const { data, setData, setDefaults, put, processing, errors, isDirty } = useForm({
        authorization_on: steps.authorization_on ?? '',
        transfer_on: steps.transfer_on ?? '',
        hosting: steps.hosting ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put('/admin/privacy/demarches', { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Démarches auprès de la CNDP')}</CardTitle>
                <CardDescription>{t('À faire par l’entreprise sur www.cndp.ma, puis à noter ici.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="space-y-4">
                    <ul className="space-y-4">
                        <Step done={Boolean(steps.authorization_on || cndpNumber)}>
                            <p>
                                {t(
                                    'Déposer la demande d’autorisation type « gestion des ressources humaines » (délibération n° 298-AU-2014). Elle couvre aussi la paie, le recrutement et les données de santé.',
                                )}
                            </p>
                            <div className="grid gap-1">
                                <Label htmlFor="authorization_on">{t('Demande déposée le')}</Label>
                                <Input
                                    id="authorization_on"
                                    type="date"
                                    className="max-w-44"
                                    value={data.authorization_on}
                                    onChange={(e) => setData('authorization_on', e.target.value)}
                                />
                                <InputError message={errors.authorization_on} />
                            </div>
                        </Step>
                        <Step done={Boolean(cndpNumber)}>
                            <p>
                                {t('Saisir le numéro du récépissé sur la page')}{' '}
                                <Link href="/admin/company" className="underline">
                                    {t('Entreprise')}
                                </Link>
                                .
                            </p>
                        </Step>
                        <Step done={steps.hosting === 'maroc' || Boolean(steps.hosting && steps.transfer_on)}>
                            <p>
                                {t(
                                    'Dire où sont les données. Un hébergeur ou un service d’e-mails hors du Maroc est un transfert à notifier à la CNDP.',
                                )}
                            </p>
                            <div className="flex flex-wrap gap-4">
                                <div className="grid gap-1">
                                    <Label htmlFor="hosting">{t('Lieu des données')}</Label>
                                    <select
                                        id="hosting"
                                        className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                                        value={data.hosting}
                                        onChange={(e) => setData('hosting', e.target.value)}
                                    >
                                        <option value="">{t('À préciser')}</option>
                                        {Object.entries(hostings).map(([value, label]) => (
                                            <option key={value} value={value}>
                                                {t(label)}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.hosting} />
                                </div>
                                {data.hosting === 'etranger' && (
                                    <div className="grid gap-1">
                                        <Label htmlFor="transfer_on">{t('Transfert notifié le')}</Label>
                                        <Input
                                            id="transfer_on"
                                            type="date"
                                            className="max-w-44"
                                            value={data.transfer_on}
                                            onChange={(e) => setData('transfer_on', e.target.value)}
                                        />
                                        <InputError message={errors.transfer_on} />
                                    </div>
                                )}
                            </div>
                        </Step>
                        <Step done={Boolean(contact)}>
                            <p>{t('Indiquer un contact pour les questions sur les données (page Entreprise).')}</p>
                        </Step>
                        <Step done={allAccepted}>
                            <p>{t('Faire accepter la notice par chaque employé (automatique à la connexion).')}</p>
                        </Step>
                    </ul>
                    <p className="text-muted-foreground text-sm">{t('Changer le lieu des données change la notice : chacun devra la relire.')}</p>
                    <Button disabled={processing || !isDirty}>{t('Enregistrer')}</Button>
                </form>
            </CardContent>
        </Card>
    );
}
