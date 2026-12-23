import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useRef, useState } from 'react';

/** The second step of signing in: a code from the app, or a recovery code. */
export default function TwoFactorChallenge() {
    const [recovery, setRecovery] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({ code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.verify'), {
            onError: () => {
                reset('code');
                input.current?.focus();
            },
        });
    };

    const toggle = () => {
        setRecovery(!recovery);
        reset('code');
        clearErrors();
        input.current?.focus();
    };

    return (
        <AuthLayout
            title={t('Double authentification')}
            description={
                recovery
                    ? t('Entrez l’un de vos codes de récupération. Chacun ne sert qu’une fois.')
                    : t('Entrez le code à 6 chiffres affiché par votre application d’authentification.')
            }
        >
            <Head title={t('Double authentification')} />

            <form onSubmit={submit} className="grid gap-6">
                <div className="grid gap-2">
                    <Label htmlFor="code">{recovery ? t('Code de récupération') : t('Code')}</Label>
                    <Input
                        id="code"
                        ref={input}
                        name="code"
                        dir="ltr"
                        required
                        autoFocus
                        autoComplete="one-time-code"
                        inputMode={recovery ? 'text' : 'numeric'}
                        maxLength={recovery ? 20 : 7}
                        className="text-center text-lg tracking-widest"
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value)}
                        aria-invalid={errors.code ? true : undefined}
                        aria-describedby={errors.code ? 'code-error' : undefined}
                    />
                    <div id="code-error" role="alert">
                        <InputError message={errors.code} />
                    </div>
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    {t('Se connecter')}
                </Button>

                <Button type="button" variant="link" onClick={toggle}>
                    {recovery ? t('Utiliser le code de l’application') : t('Téléphone perdu ? Utiliser un code de récupération')}
                </Button>
            </form>

            <div className="text-muted-foreground text-center text-sm">
                <TextLink href={route('login')}>{t('Revenir à la connexion')}</TextLink>
            </div>
        </AuthLayout>
    );
}
