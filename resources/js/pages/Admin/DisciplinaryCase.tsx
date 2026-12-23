import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import { CaseList, CaseSummary, DisciplinaryCase, DueText, sanctionText, StateBadge } from '@/components/discipline/discipline';
import { formatDate } from '@/components/employees/personal-data';
import { SelectField, TextAreaField, TextField } from '@/components/form-field';
import HrFiles from '@/components/hr-files/HrFiles';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Download, Pencil, Trash2 } from 'lucide-react';
import { FormEvent, ReactNode, useState } from 'react';

type Option = { value: string; label: string };

interface CaseProps {
    case: DisciplinaryCase;
    /** Sanctions the employee received in the 12 months before. */
    history: CaseSummary[];
    sanctions: Option[];
    outcomes: Option[];
    maxSuspensionDays: number;
    /** Company details still missing for the PDFs. */
    companyMissing: string[];
}

const today = () => new Date().toLocaleDateString('sv-SE');

/** One disciplinary case: each legal step with its date, form and paper to sign. */
export default function DisciplinaryCasePage({ case: item, history, sanctions, outcomes, maxSuspensionDays, companyMissing }: CaseProps) {
    const url = `/admin/disciplinaire/${item.id}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Dossiers disciplinaires'), href: '/admin/disciplinaire' },
        { title: item.number, href: url },
    ];
    const closed = item.closed_on !== null;
    const notified = item.notified_on !== null;
    const active = !closed && !notified;
    const decided = item.decided_on !== null;
    const heard = item.hearing_outcome !== null;

    const close = async () => {
        const reason = await promptValue({
            title: notified ? t('Annuler cette sanction ?') : t('Classer sans suite ?'),
            description: notified
                ? t('Elle reste au dossier avec son motif d’annulation, mais ne compte plus pour les sanctions suivantes ni pour la paie.')
                : t('Le dossier est conservé avec son motif, sans sanction.'),
            label: t('Motif'),
            multiline: true,
            required: true,
            confirmLabel: notified ? t('Annuler la sanction') : t('Classer'),
            cancelLabel: t('Retour'),
        });
        if (reason) router.put(`${url}/clore`, { closed_reason: reason }, { preserveScroll: true, onError: toastErrors });
    };

    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer ce dossier ?'),
            description: t('À utiliser pour une erreur de saisie : le dossier et ses fichiers sont effacés.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(url, { onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${item.number} · ${item.name}`} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <Link href="/admin/disciplinaire" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                    <ArrowLeft className="h-4 w-4 rtl:rotate-180" /> {t('Tous les dossiers')}
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold">
                            {sanctionText(item)} · {item.name}
                        </h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {item.number}
                            {item.job_title && ` · ${item.job_title}`} ·{' '}
                            <Link href={`/admin/users/${item.user_id}`} className="underline">
                                {t('Voir sa fiche')}
                            </Link>
                        </p>
                    </div>
                    <StateBadge summary={item} />
                </div>

                {item.next && (
                    <Notice>
                        {t(item.next.label)} <DueText {...item.next} />.
                    </Notice>
                )}
                {item.warnings.map((warning) => (
                    <Notice key={warning}>{warning}</Notice>
                ))}
                {companyMissing.length > 0 && (
                    <Notice>
                        {t('Pour imprimer les documents, complétez « Entreprise » :')} {companyMissing.join(', ')}.
                    </Notice>
                )}
                {closed && (
                    <Notice>
                        {t(':state le :date : :reason', {
                            state: t(item.state_label),
                            date: formatDate(item.closed_on),
                            reason: item.closed_reason,
                        })}
                    </Notice>
                )}

                <Facts item={item} url={url} sanctions={sanctions} canEdit={active && !decided} />

                <Hearing item={item} url={url} outcomes={outcomes} canEdit={active && !decided} canPrint={companyMissing.length === 0} />

                <Card>
                    <CardHeader>
                        <CardTitle>{t('3. Décision écrite')}</CardTitle>
                        <CardDescription>
                            {item.needs_hearing && !heard
                                ? t('Possible une fois l’entretien enregistré (articles 37 et 62).')
                                : t('À remettre à l’employé dans les 48 heures (article 63).')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {decided ? (
                            <>
                                <Details
                                    rows={[
                                        [t('Décidée le'), formatDate(item.decided_on)],
                                        ...(item.suspension_from
                                            ? ([
                                                  [
                                                      t('Mise à pied'),
                                                      t('du :from au :to (:days j, non payés)', {
                                                          from: formatDate(item.suspension_from),
                                                          to: formatDate(item.suspension_to),
                                                          days: item.suspension_days,
                                                      }),
                                                  ],
                                              ] as [string, string][])
                                            : []),
                                        [t('Motifs'), item.grounds],
                                    ]}
                                />
                                {companyMissing.length === 0 && <Paper href={`${url}/decision`}>{t('Décision à signer (PDF)')}</Paper>}
                            </>
                        ) : (
                            active && (!item.needs_hearing || heard) && <Decision item={item} url={url} maxDays={maxSuspensionDays} />
                        )}
                    </CardContent>
                </Card>

                {decided && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('4. Remise à l’employé')}</CardTitle>
                            <CardDescription>{t('En main propre contre reçu, ou par lettre recommandée avec accusé de réception.')}</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {notified ? (
                                <Details
                                    rows={[
                                        [t('Remise le'), formatDate(item.notified_on)],
                                        [t('Mode'), item.notified_by === 'main' ? t('En main propre') : t('Lettre recommandée')],
                                        [t('Référence'), item.notification_reference],
                                    ]}
                                />
                            ) : (
                                active && <Notification item={item} url={url} />
                            )}
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Exemplaires signés et pièces')}</CardTitle>
                        <CardDescription>
                            {t('Convocation, procès-verbal, décision, accusé de réception… Ce sont vos preuves en cas de contestation.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <HrFiles files={item.files} uploadUrl={`${url}/fichiers`} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Sanctions reçues dans les 12 mois précédents')}</CardTitle>
                        <CardDescription>
                            {t('Les sanctions sont graduelles (article 38). À partir du deuxième blâme, l’entretien est obligatoire.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <CaseList cases={history} empty={t('Aucune.')} />
                    </CardContent>
                </Card>

                {!closed && (
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={close}>
                            {notified ? t('Annuler la sanction') : t('Classer sans suite')}
                        </Button>
                        {!notified && (
                            <Button variant="outline" className="text-red-700 dark:text-red-400" onClick={remove}>
                                <Trash2 className="me-2 h-4 w-4" /> {t('Supprimer (erreur de saisie)')}
                            </Button>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}

function Notice({ children }: { children: ReactNode }) {
    return (
        <div
            role="status"
            className="flex items-start gap-3 rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-200"
        >
            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
            <p>{children}</p>
        </div>
    );
}

/** Label / value rows; long texts keep their line breaks. */
function Details({ rows }: { rows: [string, string | null][] }) {
    return (
        <dl className="divide-y text-sm">
            {rows
                .filter(([, value]) => value)
                .map(([label, value]) => (
                    <div key={label} className="grid gap-1 py-2 sm:grid-cols-3">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="whitespace-pre-line sm:col-span-2">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}

function Paper({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Button variant="outline" size="sm" asChild>
            <a href={href} target="_blank" rel="noreferrer">
                <Download className="me-2 h-4 w-4" /> {children}
            </a>
        </Button>
    );
}

function Facts({ item, url, sanctions, canEdit }: { item: DisciplinaryCase; url: string; sanctions: Option[]; canEdit: boolean }) {
    const [editing, setEditing] = useState(false);
    const form = useForm({ sanction: item.sanction as string, facts_on: item.facts_on, noticed_on: item.noticed_on, facts: item.facts });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(url, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <CardTitle>{t('1. Faits')}</CardTitle>
                {canEdit && !editing && (
                    <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
                        <Pencil className="me-2 h-4 w-4" /> {t('Modifier')}
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                {editing && canEdit ? (
                    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3">
                        <SelectField
                            id="facts-sanction"
                            label={t('Sanction envisagée')}
                            value={data.sanction}
                            onValue={(value) => setData('sanction', value)}
                            options={sanctions.map((sanction) => ({ ...sanction, label: t(sanction.label) }))}
                            error={errors.sanction}
                        />
                        <TextField
                            id="facts-on"
                            type="date"
                            label={t('Date des faits')}
                            value={data.facts_on}
                            onValue={(value) => setData('facts_on', value)}
                            error={errors.facts_on}
                            required
                        />
                        <TextField
                            id="facts-noticed"
                            type="date"
                            label={t('Constatés le')}
                            value={data.noticed_on}
                            onValue={(value) => setData('noticed_on', value)}
                            error={errors.noticed_on}
                            required
                        />
                        <TextAreaField
                            id="facts-text"
                            className="sm:col-span-3"
                            label={t('Faits reprochés')}
                            value={data.facts}
                            onValue={(value) => setData('facts', value)}
                            error={errors.facts}
                            maxLength={5000}
                            required
                        />
                        <FormButtons processing={processing} onCancel={() => setEditing(false)} className="sm:col-span-3" />
                    </form>
                ) : (
                    <Details
                        rows={[
                            [t('Date des faits'), formatDate(item.facts_on)],
                            [t('Constatés le'), formatDate(item.noticed_on)],
                            [t('Faits reprochés'), item.facts],
                        ]}
                    />
                )}
            </CardContent>
        </Card>
    );
}

function Hearing({
    item,
    url,
    outcomes,
    canEdit,
    canPrint,
}: {
    item: DisciplinaryCase;
    url: string;
    outcomes: Option[];
    canEdit: boolean;
    canPrint: boolean;
}) {
    const [form, setForm] = useState<'convoke' | 'hear' | null>(null);
    const deadline = formatDate(item.hearing_deadline);

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('2. Convocation et entretien')}</CardTitle>
                <CardDescription>
                    {item.needs_hearing
                        ? t('Obligatoire pour cette sanction : l’employé doit être entendu au plus tard le :date (8 jours, article 62).', {
                              date: deadline,
                          })
                        : t('Facultatif pour un avertissement ou un premier blâme.')}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <Details
                    rows={[
                        [t('Convoqué le'), formatDate(item.convoked_on)],
                        [
                            t('Entretien prévu'),
                            item.hearing_at && `${formatDate(item.hearing_at.slice(0, 10))} ${item.hearing_at.slice(11)} · ${item.hearing_place}`,
                        ],
                        [t('Déroulement'), item.hearing_outcome_label && `${t(item.hearing_outcome_label)} (${formatDate(item.hearing_held_on)})`],
                        [t('Délégué ou représentant syndical'), item.staff_representative],
                        [t('Explications de l’employé'), item.minutes],
                        [t('Inspecteur du travail saisi le'), formatDate(item.inspector_on)],
                    ]}
                />
                {form === 'convoke' && <ConvokeForm item={item} url={url} onDone={() => setForm(null)} />}
                {form === 'hear' && <HearForm item={item} url={url} outcomes={outcomes} onDone={() => setForm(null)} />}
                {form === null && (
                    <div className="flex flex-wrap gap-2">
                        {canEdit && item.hearing_outcome === null && (
                            <Button variant="outline" size="sm" onClick={() => setForm('convoke')}>
                                {item.hearing_at ? t('Modifier la convocation') : t('Convoquer l’employé')}
                            </Button>
                        )}
                        {canEdit && (
                            <Button variant="outline" size="sm" onClick={() => setForm('hear')}>
                                {item.hearing_outcome ? t('Modifier l’entretien') : t('Enregistrer l’entretien')}
                            </Button>
                        )}
                        {canPrint && item.hearing_at && <Paper href={`${url}/convocation`}>{t('Convocation (PDF)')}</Paper>}
                        {canPrint && item.hearing_outcome && <Paper href={`${url}/proces-verbal`}>{t('Procès-verbal (PDF)')}</Paper>}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}

function ConvokeForm({ item, url, onDone }: { item: DisciplinaryCase; url: string; onDone: () => void }) {
    const form = useForm({ convoked_on: item.convoked_on ?? today(), hearing_at: item.hearing_at ?? '', hearing_place: item.hearing_place ?? '' });
    const { data, setData, errors, processing } = form;
    const late = data.hearing_at !== '' && data.hearing_at.slice(0, 10) > item.hearing_deadline;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`${url}/convocation`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
            <TextField
                id="convoked-on"
                type="date"
                label={t('Date de la convocation')}
                value={data.convoked_on}
                onValue={(value) => setData('convoked_on', value)}
                error={errors.convoked_on}
                required
            />
            <TextField
                id="hearing-at"
                type="datetime-local"
                label={t('Entretien le')}
                value={data.hearing_at}
                onValue={(value) => setData('hearing_at', value)}
                error={errors.hearing_at}
                hint={late ? t('Après le :date : hors du délai de 8 jours.', { date: formatDate(item.hearing_deadline) }) : undefined}
                required
            />
            <TextField
                id="hearing-place"
                className="sm:col-span-2"
                label={t('Lieu')}
                value={data.hearing_place}
                onValue={(value) => setData('hearing_place', value)}
                error={errors.hearing_place}
                maxLength={150}
                required
            />
            <FormButtons processing={processing} onCancel={onDone} className="sm:col-span-2" />
        </form>
    );
}

function HearForm({ item, url, outcomes, onDone }: { item: DisciplinaryCase; url: string; outcomes: Option[]; onDone: () => void }) {
    const planned = item.hearing_at?.slice(0, 10);
    const form = useForm({
        hearing_outcome: item.hearing_outcome ?? 'tenu',
        hearing_held_on: item.hearing_held_on ?? (planned && planned <= today() ? planned : today()),
        staff_representative: item.staff_representative ?? '',
        minutes: item.minutes ?? '',
        inspector_on: item.inspector_on ?? '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`${url}/entretien`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
            <SelectField
                id="hearing-outcome"
                label={t('Déroulement')}
                value={data.hearing_outcome}
                onValue={(value) => setData('hearing_outcome', value)}
                options={outcomes.map((outcome) => ({ ...outcome, label: t(outcome.label) }))}
                error={errors.hearing_outcome}
            />
            <TextField
                id="hearing-held-on"
                type="date"
                label={t('Date')}
                value={data.hearing_held_on}
                onValue={(value) => setData('hearing_held_on', value)}
                error={errors.hearing_held_on}
                max={today()}
                required
            />
            <TextField
                id="hearing-representative"
                className="sm:col-span-2"
                label={t('Délégué ou représentant syndical')}
                hint={t('Choisi par l’employé. Laissez vide s’il n’y en avait pas.')}
                value={data.staff_representative}
                onValue={(value) => setData('staff_representative', value)}
                error={errors.staff_representative}
                maxLength={150}
            />
            <TextAreaField
                id="hearing-minutes"
                className="sm:col-span-2"
                label={data.hearing_outcome === 'tenu' ? t('Explications de l’employé') : t('Remarques')}
                hint={t('Ce texte figure dans le procès-verbal, dont l’employé reçoit une copie.')}
                value={data.minutes}
                onValue={(value) => setData('minutes', value)}
                error={errors.minutes}
                maxLength={10000}
                required={data.hearing_outcome === 'tenu'}
            />
            {data.hearing_outcome !== 'tenu' && (
                <TextField
                    id="hearing-inspector"
                    type="date"
                    label={t('Inspecteur du travail saisi le')}
                    value={data.inspector_on}
                    onValue={(value) => setData('inspector_on', value)}
                    error={errors.inspector_on}
                />
            )}
            <FormButtons processing={processing} onCancel={onDone} className="sm:col-span-2" />
        </form>
    );
}

function Decision({ item, url, maxDays }: { item: DisciplinaryCase; url: string; maxDays: number }) {
    const form = useForm({ decided_on: today(), grounds: '', suspension_from: '', suspension_days: '1' });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`${url}/decision`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3">
            <TextField
                id="decided-on"
                type="date"
                label={t('Date de la décision')}
                value={data.decided_on}
                onValue={(value) => setData('decided_on', value)}
                error={errors.decided_on}
                max={today()}
                required
            />
            {item.sanction === 'mise_a_pied' && (
                <>
                    <TextField
                        id="suspension-from"
                        type="date"
                        label={t('Mise à pied à partir du')}
                        value={data.suspension_from}
                        onValue={(value) => setData('suspension_from', value)}
                        error={errors.suspension_from}
                        required
                    />
                    <TextField
                        id="suspension-days"
                        type="number"
                        min={1}
                        max={maxDays}
                        label={t('Durée (jours calendaires)')}
                        hint={t(':max jours au plus (article 37).', { max: maxDays })}
                        value={data.suspension_days}
                        onValue={(value) => setData('suspension_days', value)}
                        error={errors.suspension_days}
                        required
                    />
                </>
            )}
            <TextAreaField
                id="grounds"
                className="sm:col-span-3"
                label={t('Motifs de la décision')}
                hint={t('Ce texte figure sur la décision remise à l’employé.')}
                value={data.grounds}
                onValue={(value) => setData('grounds', value)}
                error={errors.grounds}
                maxLength={5000}
                required
            />
            <div className="sm:col-span-3">
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer la décision')}
                </Button>
            </div>
        </form>
    );
}

function Notification({ item, url }: { item: DisciplinaryCase; url: string }) {
    const form = useForm({ notified_on: today(), notified_by: 'main', notification_reference: '' });
    const { data, setData, errors, processing } = form;
    const submit = async (event: FormEvent) => {
        event.preventDefault();
        const ok = await confirmAction({
            title: t('Enregistrer la remise ?'),
            description: t('Le dossier est alors complet : les faits, l’entretien et la décision ne changent plus.'),
            confirmLabel: t('Enregistrer'),
        });
        if (ok) form.put(`${url}/remise`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3">
            <TextField
                id="notified-on"
                type="date"
                label={t('Remise le')}
                hint={t('Au plus tard le :date.', { date: formatDate(item.notification_deadline) })}
                value={data.notified_on}
                onValue={(value) => setData('notified_on', value)}
                error={errors.notified_on}
                max={today()}
                required
            />
            <SelectField
                id="notified-by"
                label={t('Mode')}
                value={data.notified_by}
                onValue={(value) => setData('notified_by', value)}
                options={[
                    { value: 'main', label: t('En main propre') },
                    { value: 'lettre', label: t('Lettre recommandée') },
                ]}
                error={errors.notified_by}
            />
            <TextField
                id="notification-reference"
                label={t('Référence')}
                value={data.notification_reference}
                onValue={(value) => setData('notification_reference', value)}
                error={errors.notification_reference}
                maxLength={100}
            />
            <div className="sm:col-span-3">
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer la remise')}
                </Button>
            </div>
        </form>
    );
}

function FormButtons({ processing, onCancel, className = '' }: { processing: boolean; onCancel: () => void; className?: string }) {
    return (
        <div className={`flex gap-2 ${className}`}>
            <Button type="submit" disabled={processing}>
                {t('Enregistrer')}
            </Button>
            <Button type="button" variant="outline" onClick={onCancel} disabled={processing}>
                {t('Annuler')}
            </Button>
        </div>
    );
}
