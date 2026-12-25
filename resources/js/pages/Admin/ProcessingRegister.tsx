import { confirmAction } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { intlLocale, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FileSpreadsheet, FileText, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Activity {
    id: number;
    name: string;
    purpose: string;
    legal_basis: string;
    people: string;
    data: string;
    recipients: string;
    /** The same, followed by the connected programs for the entry about them. */
    recipients_text: string;
    /** Null: written from the company's periods (retention_text). */
    retention: string | null;
    retention_text: string;
    security: string;
    transfers: string | null;
    sensitive: boolean;
    cndp_number: string | null;
    cndp_filed_on: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Protection des données', href: '/admin/privacy' },
    { title: 'Registre des traitements', href: '/admin/privacy/registre' },
];

const TEXTS = [
    { key: 'purpose', label: 'Finalité', required: true },
    { key: 'legal_basis', label: 'Base légale', required: true },
    { key: 'people', label: 'Personnes concernées', required: true },
    { key: 'data', label: 'Données', required: true },
    { key: 'recipients', label: 'Destinataires', required: true },
    { key: 'retention', label: 'Durée de conservation', required: false },
    { key: 'security', label: 'Sécurité', required: true },
    { key: 'transfers', label: 'Transferts hors du Maroc', required: false },
] as const;

function ActivityForm({ activity, onDone }: { activity: Activity | null; onDone: () => void }) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: activity?.name ?? '',
        purpose: activity?.purpose ?? '',
        legal_basis: activity?.legal_basis ?? '',
        people: activity?.people ?? '',
        data: activity?.data ?? '',
        recipients: activity?.recipients ?? '',
        retention: activity?.retention ?? '',
        security: activity?.security ?? '',
        transfers: activity?.transfers ?? '',
        sensitive: activity?.sensitive ?? false,
        cndp_number: activity?.cndp_number ?? '',
        cndp_filed_on: activity?.cndp_filed_on ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (activity) put(`/admin/privacy/registre/${activity.id}`, options);
        else post('/admin/privacy/registre', options);
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-2">
                <Label htmlFor="name">{t('Nom du traitement')}</Label>
                <Input id="name" required maxLength={150} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                <InputError message={errors.name} />
            </div>
            {TEXTS.map(({ key, label, required }) => (
                <div key={key} className="grid gap-2">
                    <Label htmlFor={key}>{t(label)}</Label>
                    <Textarea
                        id={key}
                        rows={2}
                        maxLength={2000}
                        required={required}
                        placeholder={key === 'retention' ? activity?.retention_text : undefined}
                        value={data[key]}
                        onChange={(e) => setData(key, e.target.value)}
                    />
                    {key === 'retention' && activity && (
                        <p className="text-muted-foreground text-xs">
                            {t('Laissez vide pour suivre les durées réglées dans « Protection des données ».')}
                        </p>
                    )}
                    {key === 'recipients' && activity && activity.recipients_text !== activity.recipients && (
                        <p className="text-muted-foreground text-xs">
                            {t('La liste des logiciels connectés s’ajoute à la suite de ce texte, d’après « Connexions API ».')}
                        </p>
                    )}
                    <InputError message={errors[key]} />
                </div>
            ))}
            <div className="flex items-center gap-2">
                <Checkbox id="sensitive" checked={data.sensitive} onCheckedChange={(checked) => setData('sensitive', checked === true)} />
                <Label htmlFor="sensitive">{t('Contient des données sensibles (santé, sanctions…)')}</Label>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="cndp_filed_on">{t('Demande à la CNDP déposée le')}</Label>
                    <Input id="cndp_filed_on" type="date" value={data.cndp_filed_on} onChange={(e) => setData('cndp_filed_on', e.target.value)} />
                    <InputError message={errors.cndp_filed_on} />
                </div>
                <div className="grid content-start gap-2">
                    <Label htmlFor="cndp_number">{t('N° de récépissé CNDP')}</Label>
                    <Input id="cndp_number" maxLength={50} value={data.cndp_number} onChange={(e) => setData('cndp_number', e.target.value)} />
                    <InputError message={errors.cndp_number} />
                </div>
            </div>
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Annuler')}
                </Button>
                <Button disabled={processing}>{t('Enregistrer')}</Button>
            </div>
        </form>
    );
}

/** The register of processing activities: proposed by the app, corrected by the Administrateur. */
export default function ProcessingRegister({ activities }: { activities: Activity[] }) {
    const [editing, setEditing] = useState<Activity | 'new' | null>(null);

    const remove = async (activity: Activity) => {
        const ok = await confirmAction({
            title: t('Retirer « :name » du registre ?', { name: activity.name }),
            description: t('Seule cette ligne du registre est supprimée, pas les données des employés.'),
            confirmLabel: t('Retirer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/privacy/registre/${activity.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Registre des traitements')} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Registre des traitements')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t('Ce que l’entreprise fait des données personnelles. Relisez les textes proposés et corrigez-les selon vos pratiques.')}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a href="/admin/privacy/registre/pdf" download>
                                <FileText className="me-2 h-4 w-4" aria-hidden /> PDF
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a href="/admin/privacy/registre/excel" download>
                                <FileSpreadsheet className="me-2 h-4 w-4" aria-hidden /> Excel
                            </a>
                        </Button>
                        <Button onClick={() => setEditing('new')}>
                            <Plus className="me-2 h-4 w-4" aria-hidden /> {t('Ajouter')}
                        </Button>
                    </div>
                </div>

                {activities.length === 0 && <p className="text-muted-foreground text-sm">{t('Aucun traitement dans le registre.')}</p>}

                {activities.map((activity) => (
                    <Card key={activity.id}>
                        <CardHeader className="flex-row items-start justify-between gap-3">
                            <CardTitle className="flex flex-wrap items-center gap-2">
                                {activity.name}
                                {activity.sensitive && <Badge variant="outline">{t('Données sensibles')}</Badge>}
                            </CardTitle>
                            <div className="flex gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Modifier « :name »', { name: activity.name })}
                                    onClick={() => setEditing(activity)}
                                >
                                    <Pencil className="h-4 w-4" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={t('Retirer « :name »', { name: activity.name })}
                                    onClick={() => remove(activity)}
                                >
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                                {TEXTS.map(({ key, label }) => (
                                    <div key={key} className="contents">
                                        <dt className="text-muted-foreground">{t(label)}</dt>
                                        <dd className="whitespace-pre-line">
                                            {key === 'retention'
                                                ? activity.retention_text
                                                : key === 'recipients'
                                                  ? activity.recipients_text
                                                  : activity[key] || t('Non précisé')}
                                        </dd>
                                    </div>
                                ))}
                                <dt className="text-muted-foreground">CNDP</dt>
                                <dd>
                                    {activity.cndp_number
                                        ? t('Récépissé n° :n', { n: activity.cndp_number })
                                        : activity.cndp_filed_on
                                          ? t('Demande du :date', {
                                                date: new Date(`${activity.cndp_filed_on}T00:00:00`).toLocaleDateString(intlLocale()),
                                            })
                                          : t('À compléter')}
                                </dd>
                            </dl>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <Dialog open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? t('Ajouter un traitement') : t('Modifier le traitement')}</DialogTitle>
                        <DialogDescription>{t('Ces textes figurent dans le registre et ses exports.')}</DialogDescription>
                    </DialogHeader>
                    {editing !== null && <ActivityForm activity={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
