import { toastErrors } from '@/components/app-toaster';
import { confirmAction, promptValue } from '@/components/confirm-dialog';
import { formatDate } from '@/components/employees/personal-data';
import { EquipmentItem } from '@/components/equipment/equipment';
import ReturnForm from '@/components/equipment/ReturnForm';
import { Field, selectClass, SelectField, TextField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArchiveRestore, ArchiveX, Handshake, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

type Option = { value: string; label: string };

interface EquipmentProps {
    items: EquipmentItem[];
    people: { id: number; name: string }[];
    kinds: Option[];
    conditions: Option[];
    /** From an employee's file: the handover form opens on them. */
    employee: number | null;
}

type Status = 'all' | 'available' | 'out' | 'retired';

const statusOf = (item: EquipmentItem): Exclude<Status, 'all'> => (item.retired_on ? 'retired' : item.assignment_id ? 'out' : 'available');

/** « Matériel »: the company's items, who has them, and handing them out. */
export default function Equipment({ items, people, kinds, conditions, employee }: EquipmentProps) {
    const [panel, setPanel] = useState<'hand' | 'new' | null>(employee ? 'hand' : null);
    const [editing, setEditing] = useState<number | null>(null);
    const [returning, setReturning] = useState<number | null>(null);
    const [status, setStatus] = useState<Status>('all');
    const [search, setSearch] = useState('');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Matériel'), href: '/admin/materiel' },
    ];

    const count = (wanted: Status) => (wanted === 'all' ? items.length : items.filter((item) => statusOf(item) === wanted).length);
    const needle = search.trim().toLowerCase();
    const shown = items.filter(
        (item) =>
            (status === 'all' || statusOf(item) === status) &&
            [item.name, item.reference, item.holder, t(item.kind_label)].some((text) => text?.toLowerCase().includes(needle)),
    );
    const filters: { value: Status; label: string }[] = [
        { value: 'all', label: t('Tout') },
        { value: 'available', label: t('Disponible') },
        { value: 'out', label: t('Remis') },
        { value: 'retired', label: t('Sorti du parc') },
    ];

    const retire = async (item: EquipmentItem) => {
        const reason = await promptValue({
            title: t('Sortir :name du parc ?', { name: item.name }),
            description: t('Vendu, en panne, remplacé… Son historique est conservé.'),
            label: t('Motif'),
            confirmLabel: t('Sortir du parc'),
        });
        if (reason !== null)
            router.put(`/admin/materiel/${item.id}/sortir`, { retired_reason: reason }, { preserveScroll: true, onError: toastErrors });
    };

    const remove = async (item: EquipmentItem) => {
        const ok = await confirmAction({
            title: t('Supprimer :name ?', { name: item.name }),
            description: t('Possible seulement pour un matériel jamais remis.'),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/materiel/${item.id}`, { preserveScroll: true, onError: toastErrors });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Matériel')} />
            <div className="container mx-auto max-w-5xl space-y-6 px-4 py-10">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="max-w-2xl">
                        <h1 className="text-2xl font-bold">{t('Matériel')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {t(
                                'Ordinateurs, téléphones, badges, véhicules et clés confiés aux employés. Au départ d’un employé, la tâche « matériel » de sa liste attend que tout soit rendu.',
                            )}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => setPanel(panel === 'new' ? null : 'new')}>
                            <Plus className="me-2 h-4 w-4" /> {t('Ajouter un matériel')}
                        </Button>
                        <Button onClick={() => setPanel(panel === 'hand' ? null : 'hand')}>
                            <Handshake className="me-2 h-4 w-4" /> {t('Remettre à un employé')}
                        </Button>
                    </div>
                </div>

                {panel === 'new' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>{t('Nouveau matériel')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ItemForm item={null} kinds={kinds} onDone={() => setPanel(null)} />
                        </CardContent>
                    </Card>
                )}
                {panel === 'hand' && (
                    <HandOverForm
                        available={items.filter((item) => statusOf(item) === 'available')}
                        people={people}
                        conditions={conditions.filter((condition) => condition.value !== 'perdu')}
                        employee={employee}
                        onDone={() => setPanel(null)}
                    />
                )}

                <Card>
                    <CardHeader className="space-y-4">
                        <CardTitle>{t('Parc')}</CardTitle>
                        <div className="flex flex-wrap items-center gap-2">
                            {filters.map((filter) => (
                                <Button
                                    key={filter.value}
                                    size="sm"
                                    variant={status === filter.value ? 'default' : 'outline'}
                                    aria-pressed={status === filter.value}
                                    onClick={() => setStatus(filter.value)}
                                >
                                    {filter.label} ({count(filter.value)})
                                </Button>
                            ))}
                            <Input
                                type="search"
                                aria-label={t('Rechercher un matériel')}
                                placeholder={t('Nom, numéro, employé…')}
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                className="min-w-48 flex-1"
                            />
                        </div>
                    </CardHeader>
                    <CardContent>
                        {shown.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {items.length === 0 ? t('Aucun matériel pour le moment : ajoutez le premier.') : t('Aucun matériel ne correspond.')}
                            </p>
                        ) : (
                            <ul className="divide-y text-sm">
                                {shown.map((item) => (
                                    <li key={item.id} className="space-y-3 py-3">
                                        {editing === item.id ? (
                                            <ItemForm item={item} kinds={kinds} onDone={() => setEditing(null)} />
                                        ) : (
                                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                                                <div className="min-w-0 flex-1 basis-56">
                                                    <p className="font-medium">{item.name}</p>
                                                    <p className="text-muted-foreground text-xs">
                                                        {[t(item.kind_label), item.reference, item.notes].filter(Boolean).join(' · ')}
                                                    </p>
                                                </div>
                                                <Holder item={item} />
                                                <div className="flex gap-1">
                                                    {item.assignment_id && returning !== item.id && (
                                                        <Button variant="outline" size="sm" onClick={() => setReturning(item.id)}>
                                                            {t('Retour')}
                                                        </Button>
                                                    )}
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={t('Modifier :name', { name: item.name })}
                                                        onClick={() => setEditing(item.id)}
                                                    >
                                                        <Pencil className="h-4 w-4" />
                                                    </Button>
                                                    {statusOf(item) === 'available' && (
                                                        <>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={t('Sortir :name du parc', { name: item.name })}
                                                                onClick={() => retire(item)}
                                                            >
                                                                <ArchiveX className="h-4 w-4" />
                                                            </Button>
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                aria-label={t('Supprimer :name', { name: item.name })}
                                                                onClick={() => remove(item)}
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </>
                                                    )}
                                                    {item.retired_on && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={t('Remettre :name dans le parc', { name: item.name })}
                                                            onClick={() =>
                                                                router.put(
                                                                    `/admin/materiel/${item.id}/remettre`,
                                                                    {},
                                                                    { preserveScroll: true, onError: toastErrors },
                                                                )
                                                            }
                                                        >
                                                            <ArchiveRestore className="h-4 w-4" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                        {returning === item.id && item.assignment_id && (
                                            <ReturnForm assignmentId={item.assignment_id} onDone={() => setReturning(null)} />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

function Holder({ item }: { item: EquipmentItem }) {
    if (item.retired_on) {
        return (
            <span className="text-muted-foreground text-xs">
                {t('Sorti du parc le :date', { date: formatDate(item.retired_on) })}
                {item.retired_reason && ` · ${t(item.retired_reason)}`}
            </span>
        );
    }
    if (!item.holder_id) {
        return (
            <Badge variant="outline" className="border-green-600 text-green-700 dark:text-green-400">
                {t('Disponible')}
            </Badge>
        );
    }

    return (
        <span className="text-xs">
            <Link href={`/admin/users/${item.holder_id}`} className="font-medium hover:underline">
                {item.holder}
            </Link>{' '}
            <span className="text-muted-foreground">{t('depuis le :date', { date: formatDate(item.handed_on) })}</span>
            {item.holder_left && <span className="text-red-700 dark:text-red-400"> · {t('a quitté l’entreprise')}</span>}
        </span>
    );
}

function ItemForm({ item, kinds, onDone }: { item: EquipmentItem | null; kinds: Option[]; onDone: () => void }) {
    const id = item?.id ?? 'new';
    const form = useForm({
        kind: item?.kind ?? 'ordinateur',
        name: item?.name ?? '',
        reference: item?.reference ?? '',
        purchased_on: item?.purchased_on ?? '',
        value: item?.value === null || item?.value === undefined ? '' : String(item.value),
        notes: item?.notes ?? '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (item) form.put(`/admin/materiel/${item.id}`, options);
        else form.post('/admin/materiel', options);
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3">
            <SelectField
                id={`item-kind-${id}`}
                label={t('Type')}
                value={data.kind}
                onValue={(value) => setData('kind', value)}
                options={kinds.map((kind) => ({ ...kind, label: t(kind.label) }))}
                error={errors.kind}
            />
            <TextField
                id={`item-name-${id}`}
                label={t('Désignation')}
                value={data.name}
                onValue={(value) => setData('name', value)}
                error={errors.name}
                maxLength={150}
                required
            />
            <TextField
                id={`item-reference-${id}`}
                label={t('Numéro de série, plaque…')}
                value={data.reference}
                onValue={(value) => setData('reference', value)}
                error={errors.reference}
                maxLength={100}
            />
            <TextField
                id={`item-purchased-${id}`}
                type="date"
                label={t('Acheté le')}
                value={data.purchased_on}
                onValue={(value) => setData('purchased_on', value)}
                error={errors.purchased_on}
            />
            <TextField
                id={`item-value-${id}`}
                type="number"
                min={0}
                step="0.01"
                label={t('Valeur (DH)')}
                value={data.value}
                onValue={(value) => setData('value', value)}
                error={errors.value}
            />
            <TextField
                id={`item-notes-${id}`}
                label={t('Remarques')}
                value={data.notes}
                onValue={(value) => setData('notes', value)}
                error={errors.notes}
                maxLength={500}
            />
            <div className="flex gap-2 sm:col-span-3">
                <Button type="submit" disabled={processing}>
                    {t('Enregistrer')}
                </Button>
                <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
            </div>
        </form>
    );
}

function HandOverForm({
    available,
    people,
    conditions,
    employee,
    onDone,
}: {
    available: EquipmentItem[];
    people: EquipmentProps['people'];
    conditions: Option[];
    employee: number | null;
    onDone: () => void;
}) {
    const today = new Date().toLocaleDateString('sv-SE');
    const form = useForm<{ user_id: string; handed_on: string; notes: string; items: { id: number; condition: string }[] }>({
        user_id: employee && people.some((person) => person.id === employee) ? String(employee) : '',
        handed_on: today,
        notes: '',
        items: [],
    });
    const { data, setData, errors, processing } = form;
    const chosen = (item: EquipmentItem) => data.items.find((line) => line.id === item.id);
    const toggle = (item: EquipmentItem) =>
        setData('items', chosen(item) ? data.items.filter((line) => line.id !== item.id) : [...data.items, { id: item.id, condition: 'bon' }]);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        // The employee's file shows the new handover and its paper to print.
        form.post('/admin/materiel/remises', { onSuccess: () => router.visit(`/admin/users/${data.user_id}#materiel`) });
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Remettre du matériel')}</CardTitle>
                <CardDescription>{t('Choisissez tout ce qui est remis ce jour : un seul bon à signer.')}</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                    <SelectField
                        id="handover-user"
                        label={t('Employé')}
                        value={data.user_id}
                        onValue={(value) => setData('user_id', value)}
                        options={people.map((person) => ({ value: person.id, label: person.name }))}
                        placeholder={t('Choisir…')}
                        error={errors.user_id}
                        required
                    />
                    <TextField
                        id="handover-date"
                        type="date"
                        label={t('Remis le')}
                        value={data.handed_on}
                        onValue={(value) => setData('handed_on', value)}
                        error={errors.handed_on}
                        max={today}
                        required
                    />
                    <fieldset className="space-y-2 sm:col-span-2">
                        <legend className="text-sm font-medium">{t('Matériel disponible')}</legend>
                        {available.length === 0 && (
                            <p className="text-muted-foreground text-sm">{t('Rien de disponible : ajoutez d’abord un matériel.')}</p>
                        )}
                        <ul className="max-h-72 divide-y overflow-y-auto rounded-md border text-sm">
                            {available.map((item) => (
                                <li key={item.id} className="flex flex-wrap items-center gap-3 px-3 py-2">
                                    <label className="flex min-w-0 flex-1 items-center gap-3">
                                        <input type="checkbox" className="h-4 w-4" checked={Boolean(chosen(item))} onChange={() => toggle(item)} />
                                        <span className="min-w-0">
                                            {item.name}{' '}
                                            <span className="text-muted-foreground text-xs">
                                                {[t(item.kind_label), item.reference].filter(Boolean).join(' · ')}
                                            </span>
                                        </span>
                                    </label>
                                    {chosen(item) && (
                                        <select
                                            className={cn(selectClass, 'w-auto')}
                                            aria-label={t('État de :name', { name: item.name })}
                                            value={chosen(item)?.condition}
                                            onChange={(event) =>
                                                setData(
                                                    'items',
                                                    data.items.map((line) =>
                                                        line.id === item.id ? { ...line, condition: event.target.value } : line,
                                                    ),
                                                )
                                            }
                                        >
                                            {conditions.map((condition) => (
                                                <option key={condition.value} value={condition.value}>
                                                    {t(condition.label)}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {errors.items && <p className="text-sm text-red-700 dark:text-red-400">{errors.items}</p>}
                    </fieldset>
                    <Field id="handover-notes" label={t('Remarques (imprimées sur le bon)')} error={errors.notes} className="sm:col-span-2">
                        <Input id="handover-notes" value={data.notes} onChange={(event) => setData('notes', event.target.value)} maxLength={500} />
                    </Field>
                    <div className="flex gap-2 sm:col-span-2">
                        <Button type="submit" disabled={processing || data.items.length === 0}>
                            {t('Enregistrer la remise')}
                        </Button>
                        <Button type="button" variant="outline" onClick={onDone} disabled={processing}>
                            {t('Annuler')}
                        </Button>
                    </div>
                </form>
            </CardContent>
        </Card>
    );
}
