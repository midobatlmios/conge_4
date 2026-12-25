import { formatDate } from '@/components/employees/personal-data';
import { TextField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEvent } from 'react';
import { ApiKey, Limits, NoticeChange, Permission } from './types';

/** Why someone is away only completes one of these. */
const WITH_REASONS = ['leaves', 'absences'];

/** Connects a program, or changes a connected one: what it reads is chosen once. */
export default function KeyForm({
    apiKey,
    permissions,
    limits,
    notice,
    onDone,
}: {
    /** The key being changed; null for a new one. */
    apiKey: ApiKey | null;
    permissions: Permission[];
    limits: Limits;
    notice: NoticeChange;
    onDone: () => void;
}) {
    const { data, setData, post, put, processing, errors, reset } = useForm({
        name: apiKey?.name ?? '',
        purpose: apiKey?.purpose ?? '',
        provider: apiKey?.provider ?? '',
        permissions: [] as string[],
        expires_on: apiKey?.expires_on ?? limits.proposedDay,
        cndp_authorised_on: apiKey?.cndp_authorised_on ?? '',
        password: '',
    });
    const id = (field: string) => `key-${apiKey?.id ?? 'new'}-${field}`;
    // « Motif des absences » right under the two it completes.
    const place = ({ value }: Permission) => (value === 'reasons' ? 2 : WITH_REASONS.includes(value) ? 1 : 0);
    const inOrder = [...permissions].sort((one, other) => place(one) - place(other));
    const hasReasons = (chosen: string[]) => WITH_REASONS.some((value) => chosen.includes(value));
    const everyoneAccepts = data.permissions.includes('reasons') ? notice.againWithReasons : notice.again;
    const permissionError = Object.entries(errors).find(([field]) => field.startsWith('permissions'))?.[1];

    const tick = (value: string, checked: boolean) => {
        const chosen = checked ? [...data.permissions, value] : data.permissions.filter((other) => other !== value);
        setData('permissions', hasReasons(chosen) ? chosen : chosen.filter((other) => other !== 'reasons'));
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = {
            onSuccess: onDone,
            // Anything else to correct: the password is kept.
            onError: (wrong: Record<string, string>) => wrong.password && reset('password'),
        };
        if (apiKey) put(route('admin.api.update', apiKey.id), { ...options, preserveScroll: true });
        else post(route('admin.api.store'), options);
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                <TextField
                    id={id('name')}
                    label={t('Nom du logiciel')}
                    hint={t('Vos employés le liront dans la notice d’information.')}
                    value={data.name}
                    onValue={(value) => setData('name', value)}
                    error={errors.name}
                    maxLength={100}
                    autoComplete="off"
                    autoFocus
                    required
                />
                <TextField
                    id={id('purpose')}
                    label={t('À quoi sert-il ?')}
                    hint={t('Par exemple : préparer la paie. Vos employés le liront aussi.')}
                    value={data.purpose}
                    onValue={(value) => setData('purpose', value)}
                    error={errors.purpose}
                    maxLength={200}
                    autoComplete="off"
                    required
                />
                <TextField
                    id={id('provider')}
                    label={t('Prestataire qui le gère (facultatif)')}
                    hint={t('Laissez vide si votre entreprise le gère elle-même.')}
                    value={data.provider}
                    onValue={(value) => setData('provider', value)}
                    error={errors.provider}
                    maxLength={150}
                    autoComplete="off"
                />
                <TextField
                    id={id('expires_on')}
                    type="date"
                    label={t('Dernier jour de la clé')}
                    hint={t('Au plus tard le :date. Vous serez prévenu avant la fin.', { date: formatDate(limits.lastDay) })}
                    value={data.expires_on}
                    onValue={(value) => setData('expires_on', value)}
                    error={errors.expires_on}
                    // Left as it is, the date of an expired key is past.
                    min={data.expires_on === apiKey?.expires_on ? undefined : limits.firstDay}
                    max={data.expires_on === apiKey?.expires_on ? undefined : limits.lastDay}
                    required
                />
            </div>

            {apiKey ? (
                <p className="text-muted-foreground text-sm">{t('Ce que lit une clé ne change pas : pour lire autre chose, créez-en une autre.')}</p>
            ) : (
                <fieldset className="space-y-3">
                    <legend className="text-sm font-medium">{t('Ce qu’il peut lire')}</legend>
                    <p className="text-muted-foreground text-sm">
                        {t(
                            'Ne cochez que ce dont il a besoin : ce choix ne pourra plus changer. CIN, n° CNSS, RIB, salaires, adresse, certificats et dossiers disciplinaires ne sont jamais accessibles.',
                        )}
                    </p>
                    {inOrder.map(({ value, label, description }) => (
                        <div key={value} className={`flex items-start gap-3 ${value === 'reasons' ? 'ms-7' : ''}`}>
                            <Checkbox
                                id={id(value)}
                                className="mt-1"
                                checked={data.permissions.includes(value)}
                                onCheckedChange={(checked) => tick(value, checked === true)}
                                disabled={value === 'reasons' && !hasReasons(data.permissions)}
                                aria-describedby={id(`${value}-about`)}
                            />
                            <div className="space-y-1">
                                <Label htmlFor={id(value)}>{t(label)}</Label>
                                <p id={id(`${value}-about`)} className="text-muted-foreground text-sm">
                                    {t(description)}
                                </p>
                            </div>
                        </div>
                    ))}
                    <InputError message={permissionError} />
                </fieldset>
            )}

            <TextField
                id={id('cndp')}
                type="date"
                label={t('Autorisation de la CNDP reçue le (facultatif)')}
                hint={t(
                    'Seulement si ce logiciel sert à autre chose que la gestion du personnel : demandez alors cette autorisation avant de le connecter (délibération n° 298-AU-2014, article 11). La paie et le pointage font partie de la gestion du personnel.',
                )}
                value={data.cndp_authorised_on}
                onValue={(value) => setData('cndp_authorised_on', value)}
                error={errors.cndp_authorised_on}
                className="[&_input]:sm:max-w-60"
            />

            {!apiKey && (
                <p
                    className={`rounded-md border px-4 py-3 text-sm ${
                        everyoneAccepts
                            ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100'
                            : 'text-muted-foreground'
                    }`}
                >
                    {t('Votre notice d’information nommera ce logiciel.')}{' '}
                    {everyoneAccepts
                        ? t(
                              'Toutes les personnes qui ont un compte (:n) devront l’accepter de nouveau. Vous aussi, tout de suite : la clé s’affichera juste après.',
                              { n: notice.people },
                          )
                        : t('Personne n’aura à l’accepter de nouveau.')}
                </p>
            )}

            <TextField
                id={id('password')}
                type="password"
                label={t('Votre mot de passe')}
                value={data.password}
                onValue={(value) => setData('password', value)}
                error={errors.password}
                autoComplete="current-password"
                className="sm:max-w-80"
                required
            />

            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={processing}>
                    {apiKey ? t('Enregistrer') : t('Créer la clé')}
                </Button>
                <Button type="button" variant="outline" onClick={onDone}>
                    {t('Annuler')}
                </Button>
            </div>
        </form>
    );
}
