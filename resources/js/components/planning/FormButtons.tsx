import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';

export default function FormButtons({
    processing,
    label,
    onCancel,
    disabled = false,
}: {
    processing: boolean;
    label?: string;
    onCancel: () => void;
    disabled?: boolean;
}) {
    return (
        <div className="flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={onCancel}>
                {t('Annuler')}
            </Button>
            <Button type="submit" disabled={processing || disabled}>
                {label ?? t('Enregistrer')}
            </Button>
        </div>
    );
}
