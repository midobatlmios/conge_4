import { SelectField, TextAreaField, TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { MedicalVisit } from './health';

type Option = { value: string; label: string };

/** Books a visit (appointment only) or records one that took place. */
export default function VisitForm({
    visit,
    initial,
    people,
    kinds,
    results,
    onDone,
}: {
    visit: MedicalVisit | null;
    initial?: { user_id: number | null; kind?: string };
    people: { id: number; name: string }[];
    kinds: Option[];
    results: Option[];
    onDone: () => void;
}) {
    const id = visit?.id ?? 'new';
    const today = new Date().toLocaleDateString('sv-SE');
    const form = useForm({
        user_id: String(visit?.user_id ?? initial?.user_id ?? ''),
        kind: visit?.kind ?? initial?.kind ?? 'periodique',
        planned_on: visit?.planned_on ?? '',
        done_on: visit?.done_on ?? '',
        doctor: visit?.doctor ?? '',
        result: visit?.result ?? '',
        restrictions: visit?.restrictions ?? '',
        next_due_on: visit?.next_due_on ?? '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (visit) form.put(`/admin/visites-medicales/${visit.id}`, options);
        else form.post('/admin/visites-medicales', options);
    };

    return (
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {!visit && (
                <SelectField
                    id={`visit-user-${id}`}
                    label={t('Employé')}
                    value={data.user_id}
                    onValue={(value) => setData('user_id', value)}
                    options={people.map((person) => ({ value: person.id, label: person.name }))}
                    placeholder={t('Choisir…')}
                    error={errors.user_id}
                    required
                />
            )}
            <SelectField
                id={`visit-kind-${id}`}
                label={t('Type de visite')}
                value={data.kind}
                onValue={(value) => setData('kind', value)}
                options={kinds.map((kind) => ({ ...kind, label: t(kind.label) }))}
                error={errors.kind}
            />
            <TextField
                id={`visit-planned-${id}`}
                type="date"
                label={t('Rendez-vous le')}
                hint={t('L’employé est prévenu dans l’application.')}
                value={data.planned_on}
                onValue={(value) => setData('planned_on', value)}
                error={errors.planned_on}
            />
            <TextField
                id={`visit-done-${id}`}
                type="date"
                label={t('Visite faite le')}
                hint={t('À remplir après la visite.')}
                value={data.done_on}
                onValue={(value) => setData('done_on', value)}
                error={errors.done_on}
                max={today}
            />
            <TextField
                id={`visit-doctor-${id}`}
                label={t('Médecin du travail')}
                value={data.doctor}
                onValue={(value) => setData('doctor', value)}
                error={errors.doctor}
                maxLength={150}
            />
            {data.done_on !== '' && (
                <>
                    <SelectField
                        id={`visit-result-${id}`}
                        label={t('Conclusion de la fiche d’aptitude')}
                        value={data.result}
                        onValue={(value) => setData('result', value)}
                        options={results.map((result) => ({ ...result, label: t(result.label) }))}
                        placeholder={t('Choisir…')}
                        error={errors.result}
                        required
                    />
                    <TextField
                        id={`visit-next-${id}`}
                        type="date"
                        label={t('Prochaine visite')}
                        hint={t('Vide : 12 mois après (6 mois avant 18 ans).')}
                        value={data.next_due_on}
                        onValue={(value) => setData('next_due_on', value)}
                        error={errors.next_due_on}
                    />
                    <TextAreaField
                        id={`visit-restrictions-${id}`}
                        className="sm:col-span-2 lg:col-span-3"
                        rows={2}
                        label={t('Aménagements demandés')}
                        hint={t('Seulement ce que le médecin demande pour le poste (« pas de port de charges »). Jamais de diagnostic.')}
                        value={data.restrictions}
                        onValue={(value) => setData('restrictions', value)}
                        error={errors.restrictions}
                        maxLength={1000}
                    />
                </>
            )}
            <div className="flex gap-2 sm:col-span-2 lg:col-span-3">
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
