import { t } from '@/lib/i18n';

/** The company's rules for a new password (App\Support\SecurityPolicy). */
export interface PasswordRules {
    min: number;
    mixed: boolean;
}

export default function PasswordHint({ rules, id }: { rules?: PasswordRules | null; id?: string }) {
    if (!rules) return null;

    return (
        <p id={id} className="text-muted-foreground text-xs">
            {rules.mixed
                ? t('Au moins :min caractères, avec une majuscule, une minuscule et un chiffre.', { min: rules.min })
                : t('Au moins :min caractères.', { min: rules.min })}
        </p>
    );
}
