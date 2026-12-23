import { SelectField, TextAreaField, TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { WorkAccident } from './health';

type Option = { value: string; label: string };

/** An accident: what happened first, then each declaration's date as it is made. */
export default function AccidentForm({
    accident,
    employee,
    people,
    kinds,
    onDone,
}: {
    accident: WorkAccident | null;
    employee?: number | null;
    people: { id: number; name: string }[];
    kinds: Option[];
    onDone: () => void;
}) {
    const id = accident?.id ?? 'new';
    const today = new Date().toLocaleDateString('sv-SE');
    const form = useForm({
        user_id: String(accident?.user_id ?? employee ?? ''),
        kind: accident?.kind ?? 'travail',
        occurred_at: accident?.occurred_at ?? '',
        place: accident?.place ?? '',
        circumstances: accident?.circumstances ?? '',
        injuries: accident?.injuries ?? '',
        witnesses: accident?.witnesses ?? '',
        reported_on: accident?.reported_on ?? today,
        insurer: accident?.insurer ?? '',
        claim_number: accident?.claim_number ?? '',
        insurer_declared_on: accident?.insurer_declared_on ?? '',
        labour_declared_on: accident?.labour_declared_on ?? '',
        certificate_received_on: accident?.certificate_received_on ?? '',
        certificate_sent_on: accident?.certificate_sent_on ?? '',
        stop_from: accident?.stop_from ?? '',
        stop_to: accident?.stop_to ?? '',
        healed_on: accident?.healed_on ?? '',
    });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (accident) form.put(`/admin/accidents-travail/${accident.id}`, options);
        else form.post('/admin/accidents-travail', options);
    };
    /** A plain date field of the form. */
    const date = (name: keyof typeof data, label: string, hint?: string, max?: string) => (
        <TextField
            id={`accident-${name}-${id}`}
            type="date"
            label={label}
            hint={hint}
            value={data[name]}
            onValue={(value) => setData(name, value)}
            error={errors[name]}
            max={max}
            required={name === 'reported_on'}
        />
    );

    return (
        <form onSubmit={submit} className="space-y-6">
            <fieldset className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <legend className="mb-3 text-sm font-semibold">{t('Accident')}</legend>
                {!accident && (
                    <SelectField
                        id={`accident-user-${id}`}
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
                    id={`accident-kind-${id}`}
                    label={t('Type')}
                    value={data.kind}
                    onValue={(value) => setData('kind', value)}
                    options={kinds.map((kind) => ({ ...kind, label: t(kind.label) }))}
                    error={errors.kind}
                />
                <TextField
                    id={`accident-occurred-${id}`}
                    type="datetime-local"
                    label={t('Date et heure')}
                    value={data.occurred_at}
                    onValue={(value) => setData('occurred_at', value)}
                    error={errors.occurred_at}
                    required
                />
                {date('reported_on', t('Employeur informé le'), t('L’employé a 48 heures. Vos 5 jours partent de cette date.'), today)}
                <TextField
                    id={`accident-place-${id}`}
                    label={t('Lieu')}
                    value={data.place}
                    onValue={(value) => setData('place', value)}
                    error={errors.place}
                    maxLength={200}
                    required
                />
                <TextField
                    id={`accident-witnesses-${id}`}
                    label={t('Témoins')}
                    value={data.witnesses}
                    onValue={(value) => setData('witnesses', value)}
                    error={errors.witnesses}
                    maxLength={300}
                />
                <TextAreaField
                    id={`accident-circumstances-${id}`}
                    className="sm:col-span-2 lg:col-span-3"
                    rows={3}
                    label={t('Circonstances')}
                    value={data.circumstances}
                    onValue={(value) => setData('circumstances', value)}
                    error={errors.circumstances}
                    maxLength={5000}
                    required
                />
                <TextField
                    id={`accident-injuries-${id}`}
                    className="sm:col-span-2 lg:col-span-3"
                    label={t('Lésions constatées')}
                    value={data.injuries}
                    onValue={(value) => setData('injuries', value)}
                    error={errors.injuries}
                    maxLength={1000}
                />
            </fieldset>

            <fieldset className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <legend className="mb-3 text-sm font-semibold">{t('Déclarations')}</legend>
                <TextField
                    id={`accident-insurer-${id}`}
                    label={t('Assureur')}
                    value={data.insurer}
                    onValue={(value) => setData('insurer', value)}
                    error={errors.insurer}
                    maxLength={150}
                />
                {date('insurer_declared_on', t('Déclaré à l’assureur le'), t('Contre accusé de réception.'), today)}
                <TextField
                    id={`accident-claim-${id}`}
                    label={t('Numéro de dossier')}
                    value={data.claim_number}
                    onValue={(value) => setData('claim_number', value)}
                    error={errors.claim_number}
                    maxLength={100}
                />
                {date('labour_declared_on', t('Direction de l’emploi informée le'), t('Par lettre recommandée.'), today)}
                {date('certificate_received_on', t('Certificat médical reçu le'), undefined, today)}
                {date('certificate_sent_on', t('Certificat transmis à l’assureur le'), t('Dans les 48 heures.'), today)}
            </fieldset>

            <fieldset className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <legend className="mb-3 text-sm font-semibold">{t('Arrêt de travail')}</legend>
                {date('stop_from', t('Arrêt du'))}
                {date('stop_to', t('au'), t('Une visite de reprise est ensuite demandée.'))}
                {date('healed_on', t('Guérison ou consolidation le'))}
            </fieldset>

            <div className="flex gap-2">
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
