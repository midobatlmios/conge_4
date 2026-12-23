import { toastErrors } from '@/components/app-toaster';
import { confirmAction } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import EmptyState from '@/components/empty-state';
import { SelectField, TextField } from '@/components/form-field';
import { formatMoney } from '@/components/lifecycle/lifecycle';
import { SharesText } from '@/components/pay/pay';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CalendarX, HeartHandshake, Pencil, Plus, Trash2, UserPlus } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Option = { value: string; label: string };
type Person = { id: number; name: string };
type Member = {
    id: number;
    user_id: number;
    name: string;
    member_number: string | null;
    starts_on: string;
    ends_on: string | null;
    /** Its end date has passed. */
    over: boolean;
};
type Plan = {
    id: number;
    kind: string;
    kind_label: string;
    name: string;
    contract_number: string | null;
    base: string;
    base_label: string;
    employee_share: number;
    employer_share: number;
    deductible: boolean;
    ended_on: string | null;
    members: Member[];
};

interface BenefitsProps {
    plans: Plan[];
    /** Active employees, without the person signed in (nobody enrols themselves). */
    people: Person[];
    kinds: Option[];
    bases: Option[];
    /** This year's CNSS ceiling, DH a month. */
    ceiling: number;
}

const today = () => new Date().toLocaleDateString('sv-SE');

/** « Retraite et mutuelle »: the company's plans, their rates and their members. Paie only reads. */
export default function Benefits({ plans, people, kinds, bases, ceiling }: BenefitsProps) {
    const can = usePermissions();
    const [adding, setAdding] = useState(false);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Retraite et mutuelle'), href: '/admin/retraite-mutuelle' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Retraite et mutuelle')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Retraite et mutuelle')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'La part salariale est retenue sur chaque bulletin et la part patronale s’ajoute au coût employeur. Reprenez les taux de vos contrats et faites-les vérifier par votre comptable.',
                            )}
                        </p>
                    </div>
                    {can.manage_hr && (
                        <Button onClick={() => setAdding(!adding)}>
                            <Plus className="me-2 h-4 w-4" /> {t('Ajouter un régime')}
                        </Button>
                    )}
                </div>

                {adding && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Nouveau régime')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <PlanForm plan={null} kinds={kinds} bases={bases} ceiling={ceiling} onDone={() => setAdding(false)} />
                        </CardContent>
                    </Card>
                )}

                {plans.length === 0 && !adding && (
                    <Card>
                        <CardContent className="py-6">
                            <EmptyState
                                icon={HeartHandshake}
                                title={t('Aucun régime')}
                                description={t('Ajoutez la CIMR ou la mutuelle de l’entreprise, puis les employés qui y adhèrent.')}
                            />
                        </CardContent>
                    </Card>
                )}
                {plans.map((plan) => (
                    <PlanCard key={plan.id} plan={plan} people={people} kinds={kinds} bases={bases} ceiling={ceiling} canEdit={can.manage_hr} />
                ))}
            </div>
        </AppLayout>
    );
}

function PlanCard({
    plan,
    people,
    kinds,
    bases,
    ceiling,
    canEdit,
}: { plan: Plan; canEdit: boolean } & Pick<BenefitsProps, 'people' | 'kinds' | 'bases' | 'ceiling'>) {
    const [panel, setPanel] = useState<'edit' | 'join' | 'end' | null>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const { auth } = usePage<SharedData>().props;
    const members = plan.members.filter((member) => !member.over);
    const enrolled = new Set(members.map((member) => member.user_id));
    const toggle = (wanted: typeof panel) => setPanel(panel === wanted ? null : wanted);

    const remove = async () => {
        const ok = await confirmAction({
            title: t('Supprimer :name ?', { name: plan.name }),
            description: t('Possible seulement pour un régime sans aucune adhésion.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/retraite-mutuelle/${plan.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const removeMember = async (member: Member) => {
        const ok = await confirmAction({
            title: t('Supprimer l’adhésion de :name ?', { name: member.name }),
            description: t('À utiliser pour une erreur de saisie. Pour un employé qui quitte le régime, indiquez plutôt une date de fin.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/adhesions/${member.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <Card>
            <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle>
                        {plan.name}
                        {plan.ended_on && (
                            <Badge variant="outline" className="ms-2">
                                {t('Clos le :date', { date: formatDate(plan.ended_on) })}
                            </Badge>
                        )}
                    </CardTitle>
                    <CardDescription>
                        {t(plan.kind_label)}
                        {plan.contract_number && ` · ${t('contrat n° :number', { number: plan.contract_number })}`}
                        <br />
                        <SharesText plan={plan} /> ·{' '}
                        {plan.deductible ? t('part salariale déduite du revenu imposable') : t('part salariale non déductible de l’impôt')}
                    </CardDescription>
                </div>
                {canEdit && (
                    <div className="flex flex-wrap gap-2">
                        {!plan.ended_on && (
                            <>
                                <Button size="sm" onClick={() => toggle('join')} aria-expanded={panel === 'join'}>
                                    <UserPlus className="me-2 h-4 w-4" /> {t('Ajouter des adhérents')}
                                </Button>
                                <Button size="sm" variant="outline" onClick={() => toggle('edit')} aria-expanded={panel === 'edit'}>
                                    <Pencil className="me-2 h-4 w-4" /> {t('Modifier')}
                                </Button>
                            </>
                        )}
                        {plan.members.length === 0 ? (
                            <Button size="sm" variant="ghost" onClick={remove}>
                                <Trash2 className="me-2 h-4 w-4" /> {t('Supprimer')}
                            </Button>
                        ) : (
                            !plan.ended_on && (
                                <Button size="sm" variant="ghost" onClick={() => toggle('end')} aria-expanded={panel === 'end'}>
                                    <CalendarX className="me-2 h-4 w-4" /> {t('Mettre fin')}
                                </Button>
                            )
                        )}
                    </div>
                )}
            </CardHeader>
            <CardContent className="space-y-4">
                {panel === 'edit' && <PlanForm plan={plan} kinds={kinds} bases={bases} ceiling={ceiling} onDone={() => setPanel(null)} />}
                {panel === 'end' && <EndForm plan={plan} onDone={() => setPanel(null)} />}
                {panel === 'join' && (
                    <JoinForm planId={plan.id} people={people.filter((person) => !enrolled.has(person.id))} onDone={() => setPanel(null)} />
                )}
                {plan.members.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('Aucun adhérent.')}</p>
                ) : (
                    <>
                        <p className="text-sm font-medium">{t('Adhérents : :count', { count: members.length })}</p>
                        <ul className="divide-y text-sm">
                            {plan.members.map((member) => (
                                <li key={member.id} className="space-y-2 py-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <Link href={`/admin/users/${member.user_id}`} className="font-medium hover:underline">
                                                {member.name}
                                            </Link>
                                            <span className="text-muted-foreground">
                                                {member.member_number && ` · ${t('n° :number', { number: member.member_number })}`} ·{' '}
                                                {member.ends_on
                                                    ? t('Du :from au :to', { from: formatDate(member.starts_on), to: formatDate(member.ends_on) })
                                                    : t('Depuis le :date', { date: formatDate(member.starts_on) })}
                                            </span>
                                        </div>
                                        {canEdit && member.user_id !== auth.user.id && (
                                            <div className="flex gap-1">
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Modifier l’adhésion de :name', { name: member.name })}
                                                    aria-expanded={editing === member.id}
                                                    onClick={() => setEditing(editing === member.id ? null : member.id)}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                                <Button
                                                    size="icon"
                                                    variant="ghost"
                                                    aria-label={t('Supprimer l’adhésion de :name', { name: member.name })}
                                                    onClick={() => removeMember(member)}
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                        )}
                                    </div>
                                    {editing === member.id && <MemberForm member={member} onDone={() => setEditing(null)} />}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </CardContent>
        </Card>
    );
}

function PlanForm({
    plan,
    kinds,
    bases,
    ceiling,
    onDone,
}: { plan: Plan | null; onDone: () => void } & Pick<BenefitsProps, 'kinds' | 'bases' | 'ceiling'>) {
    const form = useForm({
        kind: plan?.kind ?? kinds[0].value,
        name: plan?.name ?? '',
        contract_number: plan?.contract_number ?? '',
        base: plan?.base ?? bases[0].value,
        employee_share: plan ? String(plan.employee_share) : '',
        employer_share: plan ? String(plan.employer_share) : '',
        deductible: plan?.deductible ?? true,
    });
    const { data, setData, errors } = form;
    const id = plan ? `plan-${plan.id}` : 'plan-new';
    const unit = data.base === 'forfait' ? t('DH par mois') : '%';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (plan) form.put(`/admin/retraite-mutuelle/${plan.id}`, options);
        else form.post('/admin/retraite-mutuelle', options);
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <SelectField
                    id={`${id}-kind`}
                    label={t('Type')}
                    value={data.kind}
                    onValue={(value) => setData('kind', value)}
                    options={kinds.map((kind) => ({ value: kind.value, label: t(kind.label) }))}
                    error={errors.kind}
                />
                <TextField
                    id={`${id}-name`}
                    label={t('Nom (imprimé sur le bulletin)')}
                    value={data.name}
                    onValue={(value) => setData('name', value)}
                    placeholder="CIMR Al Kamil"
                    error={errors.name}
                    required
                />
                <SelectField
                    id={`${id}-base`}
                    label={t('Calcul')}
                    value={data.base}
                    onValue={(value) => setData('base', value)}
                    options={bases.map((base) => ({ value: base.value, label: t(base.label) }))}
                    hint={data.base === 'au_dessus' ? t('Plafond CNSS cette année : :amount par mois.', { amount: formatMoney(ceiling) }) : undefined}
                    error={errors.base}
                />
                <TextField
                    id={`${id}-contract`}
                    label={t('Numéro de contrat (facultatif)')}
                    value={data.contract_number}
                    onValue={(value) => setData('contract_number', value)}
                    error={errors.contract_number}
                />
                <TextField
                    id={`${id}-employee`}
                    label={`${t('Part salariale')} (${unit})`}
                    type="number"
                    min={0}
                    step="0.001"
                    value={data.employee_share}
                    onValue={(value) => setData('employee_share', value)}
                    error={errors.employee_share}
                    required
                />
                <TextField
                    id={`${id}-employer`}
                    label={`${t('Part patronale')} (${unit})`}
                    type="number"
                    min={0}
                    step="0.001"
                    value={data.employer_share}
                    onValue={(value) => setData('employer_share', value)}
                    error={errors.employer_share}
                    required
                />
            </div>
            {data.kind === 'retraite' && (
                <p className="text-muted-foreground text-xs">
                    {t(
                        'CIMR : Al Kamil de 3 à 12 % sur tout le salaire, Al Mounassib de 6 à 12 % sur la part au-dessus du plafond CNSS ; part patronale de 1,3 fois la part salariale dans ses barèmes. Des taux différents par catégorie : créez un régime par catégorie.',
                    )}
                </p>
            )}
            <div className="space-y-1">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={data.deductible} onChange={(event) => setData('deductible', event.target.checked)} />
                    {t('La part salariale réduit le revenu imposable (IR)')}
                </label>
                <p className="text-muted-foreground text-xs">
                    {t(
                        'C’est le cas d’une caisse de retraite marocaine (CGI, art. 59-II) et d’une assurance de groupe maladie, maternité, invalidité ou décès (art. 59-IV).',
                    )}
                </p>
            </div>
            {plan && (
                <p className="text-muted-foreground text-xs">
                    {t('Un nouveau taux s’applique aux bulletins calculés ensuite ; les mois validés ne changent pas.')}
                </p>
            )}
            <FormButtons processing={form.processing} label={t('Enregistrer')} onCancel={onDone} />
        </form>
    );
}

function JoinForm({ planId, people, onDone }: { planId: number; people: Person[]; onDone: () => void }) {
    const form = useForm<{ user_ids: number[]; starts_on: string }>({ user_ids: [], starts_on: today() });
    const [search, setSearch] = useState('');
    const { data, setData, errors } = form;
    const needle = search.trim().toLowerCase();
    const shown = people.filter((person) => person.name.toLowerCase().includes(needle));
    const allShown = shown.length > 0 && shown.every((person) => data.user_ids.includes(person.id));
    const error = Object.entries(errors).find(([key]) => key.startsWith('user_ids'))?.[1];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/admin/retraite-mutuelle/${planId}/adhesions`, { preserveScroll: true, onSuccess: onDone });
    };
    const toggleAll = () => {
        const ids = shown.map((person) => person.id);
        setData('user_ids', allShown ? data.user_ids.filter((id) => !ids.includes(id)) : [...new Set([...data.user_ids, ...ids])]);
    };

    if (people.length === 0) return <p className="text-muted-foreground text-sm">{t('Tous les employés adhèrent déjà à ce régime.')}</p>;

    return (
        <form onSubmit={submit} className="space-y-3 rounded-md border p-4">
            <div className="flex flex-wrap items-end gap-3">
                <TextField
                    id={`join-${planId}-date`}
                    label={t('Adhésion à partir du')}
                    type="date"
                    value={data.starts_on}
                    onValue={(value) => setData('starts_on', value)}
                    error={errors.starts_on}
                    required
                />
                <Input
                    type="search"
                    aria-label={t('Rechercher un employé')}
                    placeholder={t('Rechercher un employé')}
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    className="min-w-48 flex-1"
                />
                <Button type="button" variant="outline" onClick={toggleAll} disabled={shown.length === 0}>
                    {allShown ? t('Tout décocher') : t('Tout cocher')}
                </Button>
            </div>
            <ul className="grid max-h-64 gap-1 overflow-y-auto sm:grid-cols-2" tabIndex={0} aria-label={t('Employés')}>
                {shown.map((person) => (
                    <li key={person.id}>
                        <label className="flex items-center gap-2 py-1 text-sm">
                            <input
                                type="checkbox"
                                checked={data.user_ids.includes(person.id)}
                                onChange={(event) =>
                                    setData(
                                        'user_ids',
                                        event.target.checked ? [...data.user_ids, person.id] : data.user_ids.filter((id) => id !== person.id),
                                    )
                                }
                            />
                            {person.name}
                        </label>
                    </li>
                ))}
            </ul>
            {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}
            <p className="text-muted-foreground text-xs">
                {t('Les cotisations sont dues pour chaque mois couvert, même en partie : du mois d’adhésion au mois de fin.')}
            </p>
            <FormButtons processing={form.processing} label={t('Ajouter (:count)', { count: data.user_ids.length })} onCancel={onDone} />
        </form>
    );
}

function MemberForm({ member, onDone }: { member: Member; onDone: () => void }) {
    const form = useForm({ member_number: member.member_number ?? '', starts_on: member.starts_on, ends_on: member.ends_on ?? '' });
    const { data, setData, errors } = form;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/adhesions/${member.id}`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-3 rounded-md border p-4">
            <div className="grid gap-3 sm:grid-cols-3">
                <TextField
                    id={`member-${member.id}-number`}
                    label={t('Numéro d’adhérent')}
                    value={data.member_number}
                    onValue={(value) => setData('member_number', value)}
                    error={errors.member_number}
                />
                <TextField
                    id={`member-${member.id}-from`}
                    label={t('Adhésion à partir du')}
                    type="date"
                    value={data.starts_on}
                    onValue={(value) => setData('starts_on', value)}
                    error={errors.starts_on}
                    required
                />
                <TextField
                    id={`member-${member.id}-to`}
                    label={t('Date de fin (facultatif)')}
                    type="date"
                    value={data.ends_on}
                    onValue={(value) => setData('ends_on', value)}
                    error={errors.ends_on}
                />
            </div>
            <FormButtons processing={form.processing} label={t('Enregistrer')} onCancel={onDone} />
        </form>
    );
}

function EndForm({ plan, onDone }: { plan: Plan; onDone: () => void }) {
    const form = useForm({ ended_on: today() });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/retraite-mutuelle/${plan.id}/fin`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="space-y-3 rounded-md border p-4">
            <TextField
                id={`end-${plan.id}`}
                label={t('Fin du contrat')}
                type="date"
                className="max-w-xs"
                value={form.data.ended_on}
                onValue={(value) => form.setData('ended_on', value)}
                hint={t('Toutes les adhésions en cours prennent fin ce jour-là. C’est définitif.')}
                error={form.errors.ended_on}
                required
            />
            <FormButtons processing={form.processing} label={t('Mettre fin au régime')} onCancel={onDone} />
        </form>
    );
}

function FormButtons({ processing, label, onCancel }: { processing: boolean; label: string; onCancel: () => void }) {
    return (
        <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={onCancel}>
                {t('Annuler')}
            </Button>
            <Button type="submit" disabled={processing}>
                {label}
            </Button>
        </div>
    );
}
