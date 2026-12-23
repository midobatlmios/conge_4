import { TextField } from '@/components/form-field';
import { t } from '@/lib/i18n';

/** The day a change starts, when someone's days depend on what is changed. */
export default function AppliesFrom({ id, value, onValue, error }: { id: string; value: string; onValue: (value: string) => void; error?: string }) {
    return (
        <TextField
            id={id}
            label={t('Appliquer à partir du')}
            type="date"
            className="max-w-sm"
            value={value}
            onValue={onValue}
            hint={t('Les jours d’avant gardent leurs heures. Une date passée recalcule les pointages, jamais les bulletins validés.')}
            error={error}
            required
        />
    );
}
