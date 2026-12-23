import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Policy {
    password_min_length: number;
    password_mixed: boolean;
    password_expiry_days: number | null;
    max_attempts: number;
    lockout_minutes: number;
    two_factor: 'none' | 'hr' | 'all';
}

interface Props {
    policy: Policy;
    twoFactor: { enabled: number; total: number; hrWithout: string[] };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Sécurité des connexions', href: '/admin/securite' },
];

type NumberField = 'password_min_length' | 'password_expiry_days' | 'max_attempts' | 'lockout_minutes';

/** The company's sign-in rules, for the Administrateur. */
export default function Security({ policy, twoFactor }: Props) {
    const { data, setData, setDefaults, put, processing, errors, isDirty } = useForm({
        ...policy,
        password_min_length: String(policy.password_min_length),
        password_expiry_days: String(policy.password_expiry_days ?? ''),
        max_attempts: String(policy.max_attempts),
        lockout_minutes: String(policy.lockout_minutes),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // What was just saved is the new starting point for isDirty.
        put(route('admin.security.update'), { preserveScroll: true, onSuccess: () => setDefaults() });
    };

    const number = (field: NumberField, label: string, min: number, max: number, hint?: string) => (
        <div className="grid content-start gap-2">
            <Label htmlFor={field}>{label}</Label>
            <Input
                id={field}
                type="number"
                min={min}
                max={max}
                required={field !== 'password_expiry_days'}
                className="max-w-32"
                value={data[field]}
                onChange={(e) => setData(field, e.target.value)}
                aria-describedby={hint ? `${field}-hint` : undefined}
            />
            {hint && (
                <p id={`${field}-hint`} className="text-muted-foreground text-xs">
                    {hint}
                </p>
            )}
            <InputError message={errors[field]} />
        </div>
    );

    const choices: { value: Policy['two_factor']; label: string }[] = [
        { value: 'none', label: t('Au choix de chacun') },
        { value: 'hr', label: t('Obligatoire pour les comptes Administrateur, RH et Paie') },
        { value: 'all', label: t('Obligatoire pour tout le monde') },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Sécurité des connexions')} />
            <form onSubmit={submit} className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div>
                    <h1 className="text-2xl font-bold">{t('Sécurité des connexions')}</h1>
                    <p className="text-muted-foreground mt-1 text-sm">{t('Ces règles valent pour tous les comptes de votre entreprise.')}</p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Double authentification')}</CardTitle>
                        <CardDescription>
                            {t('Un code du téléphone en plus du mot de passe. Les comptes concernés l’activent à leur prochaine page.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <fieldset className="space-y-2">
                            <legend className="sr-only">{t('Double authentification')}</legend>
                            {choices.map((choice) => (
                                <label key={choice.value} className="flex items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="two_factor"
                                        value={choice.value}
                                        checked={data.two_factor === choice.value}
                                        onChange={() => setData('two_factor', choice.value)}
                                    />
                                    {choice.label}
                                </label>
                            ))}
                        </fieldset>
                        <InputError message={errors.two_factor} />
                        <p className="text-muted-foreground text-sm">
                            {t(':n compte(s) actif(s) sur :total l’utilisent.', { n: twoFactor.enabled, total: twoFactor.total })}
                            {twoFactor.hrWithout.length > 0 && (
                                <> {t('Comptes Administrateur, RH et Paie sans : :names.', { names: twoFactor.hrWithout.join(', ') })}</>
                            )}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Mots de passe')}</CardTitle>
                        <CardDescription>
                            {t('La longueur et la composition s’appliquent aux prochains mots de passe choisis, pas à ceux déjà en place.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6 sm:grid-cols-2">
                        {number('password_min_length', t('Longueur minimale (caractères)'), 8, 64)}
                        {number(
                            'password_expiry_days',
                            t('À changer tous les (jours)'),
                            30,
                            730,
                            t('Laissez vide pour ne jamais demander de le changer. Sinon, de 30 à 730 jours.'),
                        )}
                        <div className="flex items-center gap-2 sm:col-span-2">
                            <Checkbox
                                id="password_mixed"
                                checked={data.password_mixed}
                                onCheckedChange={(checked) => setData('password_mixed', checked === true)}
                            />
                            <Label htmlFor="password_mixed">{t('Exiger une majuscule, une minuscule et un chiffre')}</Label>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Blocage après des essais manqués')}</CardTitle>
                        <CardDescription>
                            {t('Le compte se débloque tout seul après ce délai, ou dès qu’un nouveau mot de passe lui est donné.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-6 sm:grid-cols-2">
                        {number('max_attempts', t('Essais autorisés'), 3, 10)}
                        {number(
                            'lockout_minutes',
                            t('Durée du blocage (minutes)'),
                            1,
                            1440,
                            t('Pour le code du téléphone, le blocage dure toujours au moins 15 minutes.'),
                        )}
                    </CardContent>
                </Card>

                <Button disabled={processing || !isDirty}>{t('Enregistrer')}</Button>
            </form>
        </AppLayout>
    );
}
