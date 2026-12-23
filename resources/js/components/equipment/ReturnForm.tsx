import { SelectField, TextField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';

const CONDITIONS = [
    { value: 'neuf', label: 'Neuf' },
    { value: 'bon', label: 'Bon état' },
    { value: 'use', label: 'Usé' },
    { value: 'endommage', label: 'Endommagé' },
    { value: 'perdu', label: 'Perdu ou non rendu' },
];

/** One item comes back (or is declared lost, which takes it out of the stock). */
export default function ReturnForm({ assignmentId, onDone }: { assignmentId: number; onDone: () => void }) {
    const today = new Date().toLocaleDateString('sv-SE');
    const form = useForm({ returned_on: today, condition_in: 'bon', return_notes: '' });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(`/admin/materiel/affectations/${assignmentId}/retour`, { preserveScroll: true, onSuccess: onDone });
    };

    return (
        <form onSubmit={submit} className="grid gap-3 rounded-md border p-3 sm:grid-cols-3">
            <TextField
                id={`returned-on-${assignmentId}`}
                type="date"
                label={t('Rendu le')}
                value={data.returned_on}
                onValue={(value) => setData('returned_on', value)}
                error={errors.returned_on}
                max={today}
                required
            />
            <SelectField
                id={`condition-in-${assignmentId}`}
                label={t('État au retour')}
                value={data.condition_in}
                onValue={(value) => setData('condition_in', value)}
                options={CONDITIONS.map((condition) => ({ ...condition, label: t(condition.label) }))}
                hint={data.condition_in === 'perdu' ? t('Il sera sorti du parc.') : undefined}
                error={errors.condition_in}
            />
            <TextField
                id={`return-notes-${assignmentId}`}
                label={t('Remarques')}
                value={data.return_notes}
                onValue={(value) => setData('return_notes', value)}
                error={errors.return_notes}
                maxLength={500}
            />
            <div className="flex gap-2 sm:col-span-3">
                <Button type="submit" size="sm" disabled={processing}>
                    {t('Enregistrer le retour')}
                </Button>
                <Button type="button" size="sm" variant="outline" onClick={onDone} disabled={processing}>
                    {t('Annuler')}
                </Button>
            </div>
        </form>
    );
}
