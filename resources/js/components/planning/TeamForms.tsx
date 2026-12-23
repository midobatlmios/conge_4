import { SelectField, TextField } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import FormButtons from './FormButtons';
import { nextMonday, today } from './planning';
import { Cycle, Person, rowsOf, Shift, shiftNames, Team } from './schedules';

/** A new team, or another name for one. */
export function TeamForm({ team, onDone }: { team: Team | null; onDone: () => void }) {
    const form = useForm({ name: team?.name ?? '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (team) form.put(`/admin/equipes/${team.id}`, options);
        else form.post('/admin/equipes', options);
    };

    return (
        <form onSubmit={submit} className="space-y-4 rounded-md border p-4">
            <TextField
                id={`team-${team?.id ?? 'new'}-name`}
                label={t('Nom de l’équipe')}
                placeholder={t('Équipe A')}
                className="max-w-sm"
                value={form.data.name}
                onValue={(value) => form.setData('name', value)}
                error={form.errors.name}
                maxLength={60}
                required
            />
            <FormButtons processing={form.processing} onCancel={onDone} />
        </form>
    );
}

/** Several people join a team on the same day, and leave the one they were in. */
export function JoinForm({ team, teams, people, onDone }: { team: Team; teams: Team[]; people: Person[]; onDone: () => void }) {
    const form = useForm<{ user_ids: number[]; starts_on: string }>({ user_ids: [], starts_on: today() });
    const [search, setSearch] = useState('');
    const { data, setData, errors } = form;
    const needle = search.trim().toLowerCase();
    const shown = people.filter((person) => `${person.name} ${person.job_title ?? ''}`.toLowerCase().includes(needle));
    const error = Object.entries(errors).find(([key]) => key.startsWith('user_ids'))?.[1];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/admin/equipes/${team.id}/membres`, { preserveScroll: true, onSuccess: onDone });
    };

    if (people.length === 0) return <p className="text-muted-foreground text-sm">{t('Tous les employés sont déjà dans cette équipe.')}</p>;

    return (
        <form onSubmit={submit} className="space-y-3 rounded-md border p-4">
            <div className="flex flex-wrap items-end gap-3">
                <TextField
                    id={`join-${team.id}-date`}
                    label={t('Dans l’équipe à partir du')}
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
            </div>
            <ul className="grid max-h-64 gap-1 overflow-y-auto sm:grid-cols-2" tabIndex={0} aria-label={t('Employés')}>
                {shown.map((person) => {
                    const current = teams.find((other) => other.id === person.team_id);
                    return (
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
                                <span>
                                    {person.name}
                                    {(current || person.job_title) && (
                                        <span className="text-muted-foreground text-xs"> · {current?.name ?? person.job_title}</span>
                                    )}
                                </span>
                            </label>
                        </li>
                    );
                })}
            </ul>
            {error && <p className="text-sm text-red-700 dark:text-red-400">{error}</p>}
            <p className="text-muted-foreground text-xs">
                {t('Un employé déjà dans une autre équipe la quitte la veille. Chacun est prévenu dans l’application.')}
            </p>
            <FormButtons
                processing={form.processing}
                disabled={data.user_ids.length === 0}
                label={t('Ajouter (:count)', { count: data.user_ids.length })}
                onCancel={onDone}
            />
        </form>
    );
}

/** A team, or everyone without one, follows a cycle from a day on. */
export function AssignForm({ teamId, cycles, shifts, onDone }: { teamId: number | null; cycles: Cycle[]; shifts: Shift[]; onDone: () => void }) {
    const form = useForm({
        work_team_id: teamId,
        work_cycle_id: String(cycles[0]?.id ?? ''),
        starts_on: nextMonday(today()),
        ends_on: '',
        first: '0',
    });
    const { data, setData, errors } = form;
    const cycle = cycles.find((other) => other.id === Number(data.work_cycle_id));
    const id = `assign-${teamId ?? 'everyone'}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/periodes', { preserveScroll: true, onSuccess: onDone });
    };

    if (!cycle) return <p className="text-muted-foreground rounded-md border p-4 text-sm">{t('Créez d’abord un cycle.')}</p>;

    const starts = cycle.weekly
        ? rowsOf(cycle.days).map((week, i) => ({
              value: i,
              label: [t('Semaine :number', { number: i + 1 }), shiftNames(week, shifts) || t('Repos')].join(' : '),
          }))
        : cycle.days.map((shift, i) => ({
              value: i,
              label: [t('Jour :number', { number: i + 1 }), shiftNames([shift], shifts) || t('Repos')].join(' : '),
          }));

    return (
        <form onSubmit={submit} className="space-y-4 rounded-md border p-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <SelectField
                    id={`${id}-cycle`}
                    label={t('Cycle')}
                    value={data.work_cycle_id}
                    onValue={(value) => setData((previous) => ({ ...previous, work_cycle_id: value, first: '0' }))}
                    options={cycles.map((option) => ({ value: option.id, label: option.name }))}
                    error={errors.work_cycle_id}
                />
                <SelectField
                    id={`${id}-first`}
                    label={t('Commencer par')}
                    value={data.first}
                    onValue={(value) => setData('first', value)}
                    options={starts}
                    hint={starts.length > 1 ? t('Donnez un départ différent à chaque équipe pour qu’elles se relaient.') : undefined}
                    disabled={starts.length === 1}
                    error={errors.first}
                />
                <TextField
                    id={`${id}-from`}
                    label={t('Premier jour')}
                    type="date"
                    value={data.starts_on}
                    onValue={(value) => setData('starts_on', value)}
                    hint={data.starts_on < today() ? t('Date passée : les pointages sont recalculés, jamais les bulletins validés.') : undefined}
                    error={errors.starts_on}
                    required
                />
                <TextField
                    id={`${id}-to`}
                    label={t('Dernier jour (facultatif)')}
                    type="date"
                    min={data.starts_on || undefined}
                    value={data.ends_on}
                    onValue={(value) => setData('ends_on', value)}
                    hint={t('Pour une période : Ramadan, saison, inventaire. Ensuite, les heures d’avant reprennent.')}
                    error={errors.ends_on}
                />
            </div>
            <FormButtons processing={form.processing} label={t('Donner ce cycle')} onCancel={onDone} />
        </form>
    );
}
