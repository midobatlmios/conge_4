import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import DataExportCard from '@/components/privacy/DataExportCard';
import { type NoticeSection } from '@/components/privacy/NoticeText';
import NoticeVersions from '@/components/privacy/NoticeVersions';
import RetentionCard, { type Periods } from '@/components/privacy/RetentionCard';
import StepsCard, { type Steps } from '@/components/privacy/StepsCard';
import SupportAccessCard, { type SupportAccess } from '@/components/privacy/SupportAccessCard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { useOnPremise } from '@/lib/single-address';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ClipboardList, History } from 'lucide-react';
import { useState } from 'react';

interface Due {
    certificates: { name: string | null; leave: string }[];
    /** Of a type kept less long than the folder. */
    documents: { id: number; label: string; name: string; left: string }[];
    personal: { name: string; left: string }[];
    anonymize: { name: string; left: string | null; again: boolean }[];
    /** Applications not hired, older than the retention period. */
    candidates: number;
}

interface PrivacyRegisterProps {
    cndpNumber: string | null;
    contact: string | null;
    retention: Periods;
    limits: Record<keyof Periods, [number, number]>;
    documentPeriods: Record<string, number>;
    documentTypes: { value: string; label: string }[];
    steps: Steps;
    hostings: Record<string, string>;
    versions: { number: number; at: string; must_accept: boolean; accepted: number; content: NoticeSection[] }[];
    acknowledged: number;
    employees: number;
    notAcknowledged: string[];
    due: Due;
    supportAccess: SupportAccess;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Protection des données', href: '/admin/privacy' },
];

const frDate = (iso: string) => new Date(iso.length === 10 ? `${iso}T00:00:00` : iso).toLocaleDateString(intlLocale());

/** For the Administrateur: who accepted the notice, what is due for deletion, the periods and the steps with the CNDP. */
export default function PrivacyRegister({
    cndpNumber,
    contact,
    retention,
    limits,
    documentPeriods,
    documentTypes,
    steps,
    hostings,
    versions,
    acknowledged,
    employees,
    notAcknowledged,
    due,
    supportAccess,
}: PrivacyRegisterProps) {
    const onPremise = useOnPremise();
    const [applying, setApplying] = useState(false);
    const dueCount = due.certificates.length + due.documents.length + due.personal.length + due.anonymize.length + due.candidates;

    const applyRetention = async () => {
        const ok = await confirmAction({
            title: t('Appliquer les durées de conservation ?'),
            description: t(
                'Supprimer définitivement :p0 certificat(s) médical(aux), les données de :p1 ancien(s) employé(s), :p4 document(s) de dossier, anonymiser :p2 compte(s) et supprimer :p3 candidature(s) expirée(s) ? Cette action est irréversible.',
                { p0: due.certificates.length, p1: due.personal.length, p2: due.anonymize.length, p3: due.candidates, p4: due.documents.length },
            ),
            confirmLabel: t('Supprimer définitivement'),
            destructive: true,
        });
        if (!ok) return;
        setApplying(true);
        router.post('/admin/privacy/retention', {}, { preserveScroll: true, onError: toastErrors, onFinish: () => setApplying(false) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Protection des données')} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Protection des données')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t('Loi n° 09-08 : registre du traitement, notice, journal des accès et conservation.')}
                        </p>
                    </div>
                    <div className="flex gap-2 print:hidden">
                        <Button variant="outline" asChild>
                            <Link href="/admin/privacy/log">
                                <History className="me-2 h-4 w-4" /> {t('Journal des accès')}
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/admin/privacy/registre">
                                <ClipboardList className="me-2 h-4 w-4" /> {t('Registre des traitements')}
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-2 print:hidden">
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Notice acceptée')}</CardTitle>
                            <CardDescription>
                                {acknowledged} {t('employé')}
                                {acknowledged > 1 ? 's' : ''} {t('actif')}
                                {acknowledged > 1 ? 's' : ''} {t('sur')} {employees}.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {notAcknowledged.length === 0 ? (
                                <p className="text-sm text-green-700 dark:text-green-400">{t('Tout le monde a pris connaissance de la notice.')}</p>
                            ) : (
                                <>
                                    <p className="text-muted-foreground mb-2 text-xs">
                                        {t("Pas encore (la notice s'affiche à leur prochaine connexion) :")}
                                    </p>
                                    <div className="flex flex-wrap gap-1">
                                        {notAcknowledged.map((name) => (
                                            <Badge key={name} variant="outline">
                                                {name}
                                            </Badge>
                                        ))}
                                    </div>
                                </>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Durées de conservation')}</CardTitle>
                            <CardDescription>
                                {dueCount === 0 ? t('Rien à supprimer pour le moment.') : t(':p0 élément(s) arrivé(s) à échéance.', { p0: dueCount })}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            {due.certificates.length > 0 && (
                                <p>
                                    {due.certificates.length} {t('certificat(s) médical(aux) de plus de')} {retention.medical_certificates_years}{' '}
                                    {t('ans.')}
                                </p>
                            )}
                            {due.documents.map((d) => (
                                <p key={`d-${d.id}`}>
                                    {t('Document « :label » de :name', { label: d.label, name: d.name })} {t('(parti le')} {frDate(d.left)}).
                                </p>
                            ))}
                            {due.personal.map((p) => (
                                <p key={`p-${p.name}`}>
                                    {t('Données de')} {p.name} {t('(parti le')} {frDate(p.left)}).
                                </p>
                            ))}
                            {due.anonymize.map((p) => (
                                <p key={`a-${p.name}`}>
                                    {p.again
                                        ? t('Compléter l’anonymisation de :name : une version précédente avait laissé des données.', { name: p.name })
                                        : `${t('Anonymiser')} ${p.name}`}{' '}
                                    {p.left && !p.again && (
                                        <>
                                            {t('(parti le')} {frDate(p.left)}).
                                        </>
                                    )}
                                </p>
                            ))}
                            {due.candidates > 0 && (
                                <p>{t(':n candidature(s) non retenue(s) arrivée(s) à échéance, avec leur CV.', { n: due.candidates })}</p>
                            )}
                            {dueCount > 0 && (
                                <Button variant="destructive" size="sm" onClick={applyRetention} disabled={applying}>
                                    {t('Appliquer la conservation')}
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {onPremise ? <DataExportCard /> : <SupportAccessCard support={supportAccess} />}

                <RetentionCard periods={retention} limits={limits} documentPeriods={documentPeriods} documentTypes={documentTypes} />

                <StepsCard
                    steps={steps}
                    hostings={hostings}
                    cndpNumber={cndpNumber}
                    contact={contact}
                    allAccepted={acknowledged === employees && employees > 0}
                />

                <NoticeVersions versions={versions} />
            </div>
        </AppLayout>
    );
}
