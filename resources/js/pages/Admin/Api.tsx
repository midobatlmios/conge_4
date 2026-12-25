import CopyField from '@/components/api/CopyField';
import KeyDetails from '@/components/api/KeyDetails';
import KeyForm from '@/components/api/KeyForm';
import RevokeDialog from '@/components/api/RevokeDialog';
import { ApiKey, Limits, NoticeChange, Permission } from '@/components/api/types';
import EmptyState from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { KeyRound, Plug, Plus } from 'lucide-react';
import { useState } from 'react';

interface Props {
    /** Working keys first, revoked ones last. */
    keys: ApiKey[];
    /** The key just made: only this once. */
    newKey: { name: string; text: string } | null;
    permissions: Permission[];
    limits: Limits;
    notice: NoticeChange;
    baseUrl: string;
    docsUrl: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Connexions API', href: '/admin/api' },
];

/** The programs connected to the company's space and their keys, for the Administrateur. */
export default function Api({ keys, newKey, permissions, limits, notice, baseUrl, docsUrl }: Props) {
    /** The form that is open: a new key, or the id of the one being changed. */
    const [form, setForm] = useState<'new' | number | null>(null);
    const [revoking, setRevoking] = useState<ApiKey | null>(null);
    const connected = keys.filter((key) => key.state !== 'revoked');
    const revoked = keys.filter((key) => key.state === 'revoked');
    const formProps = { permissions, limits, notice, onDone: () => setForm(null) };

    const connect = (
        <Button onClick={() => setForm('new')}>
            <Plus aria-hidden /> {t('Connecter un logiciel')}
        </Button>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Connexions API')} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-xl">
                        <h1 className="text-2xl font-bold">{t('Connexions API')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Un logiciel de paie, une pointeuse ou un tableau de bord peut lire les données que vous choisissez, sans pouvoir les modifier.',
                            )}
                        </p>
                    </div>
                    {connected.length > 0 && form !== 'new' && connect}
                </div>

                {newKey && (
                    <section
                        aria-labelledby="new-key"
                        className="space-y-3 rounded-lg border border-green-300 bg-green-50 px-4 py-4 text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-100"
                    >
                        <h2 id="new-key" className="flex items-center gap-2 font-semibold">
                            <KeyRound className="h-5 w-5 shrink-0" aria-hidden />
                            {t('Copiez maintenant la clé de « :name »', { name: newKey.name })}
                        </h2>
                        <p className="text-sm">{t('Elle ne sera plus affichée. Transmettez-la par un moyen sûr, comme un mot de passe.')}</p>
                        <CopyField label={t('Clé')} value={newKey.text} />
                    </section>
                )}

                {form === 'new' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Connecter un logiciel')}</CardTitle>
                            <CardDescription>
                                {t('Une clé par logiciel : vous pourrez en retirer une sans couper les autres. Elle ne s’affiche qu’une fois.')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <KeyForm apiKey={null} {...formProps} />
                        </CardContent>
                    </Card>
                )}

                {connected.length === 0 && form !== 'new' && (
                    <EmptyState
                        icon={Plug}
                        title={t('Aucun logiciel connecté')}
                        description={t(
                            'Chaque logiciel aura sa propre clé, limitée aux données que vous cochez et valable jusqu’à la date que vous fixez.',
                        )}
                        action={connect}
                    />
                )}

                {connected.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Logiciels connectés')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="divide-y">
                                {connected.map((key) => (
                                    <li key={key.id} className="py-5 first:pt-0 last:pb-0">
                                        {form === key.id ? (
                                            <KeyForm apiKey={key} {...formProps} />
                                        ) : (
                                            <KeyDetails
                                                apiKey={key}
                                                permissions={permissions}
                                                days={limits.days}
                                                actions={
                                                    <>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            aria-label={t('Modifier :name', { name: key.name })}
                                                            onClick={() => setForm(key.id)}
                                                        >
                                                            {t('Modifier')}
                                                        </Button>
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            aria-label={t('Retirer :name', { name: key.name })}
                                                            onClick={() => setRevoking(key)}
                                                        >
                                                            {t('Retirer')}
                                                        </Button>
                                                    </>
                                                }
                                            />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Pour votre prestataire')}</CardTitle>
                        <CardDescription>
                            {t('Donnez-lui la clé et ces deux adresses. Chaque clé a droit à :n appels par minute.', { n: limits.callsPerMinute })}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <CopyField label={t('Adresse de l’API')} value={baseUrl} />
                        <CopyField label={t('Documentation de l’API')} value={docsUrl} />
                        <a href={docsUrl} target="_blank" rel="noreferrer" className="inline-block text-sm underline underline-offset-4">
                            {t('Ouvrir la documentation')}
                        </a>
                    </CardContent>
                </Card>

                {revoked.length > 0 && (
                    <details className="rounded-lg border px-4 py-3">
                        <summary className="cursor-pointer text-sm font-medium">{t('Clés retirées (:n)', { n: revoked.length })}</summary>
                        <p className="text-muted-foreground mt-2 text-sm">
                            {t('Elles restent ici : cette liste dit quels logiciels ont lu des données de vos employés.')}
                        </p>
                        <ul className="mt-2 divide-y">
                            {revoked.map((key) => (
                                <li key={key.id} className="py-4">
                                    <KeyDetails apiKey={key} permissions={permissions} days={limits.days} />
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
            </div>
            {revoking && <RevokeDialog apiKey={revoking} onClose={() => setRevoking(null)} />}
        </AppLayout>
    );
}
