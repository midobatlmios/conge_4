// Components
import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

export default function VerifyEmail({ status }: { status?: string }) {
    const { post, processing } = useForm({});
    // The mail server refused it, at sign-up or just now: the account is fine, only the e-mail is missing.
    const failed = status === 'verification-link-failed';

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <AuthLayout
            title={t('Vérifiez votre adresse e-mail')}
            description={
                failed
                    ? t('Votre compte est bien créé : il ne reste qu’à confirmer votre adresse.')
                    : t('Cliquez sur le lien reçu par e-mail pour vérifier votre adresse. Rien reçu ? Demandez un nouveau lien.')
            }
        >
            <Head title={t("Vérification de l'e-mail")} />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-700 dark:text-green-400">
                    {t("Un nouveau lien de vérification a été envoyé à l'adresse e-mail que vous avez fournie lors de l'inscription.")}
                </div>
            )}

            {failed && (
                <p role="alert" className="text-destructive mb-4 text-center text-sm font-medium">
                    {t('L’e-mail de confirmation n’a pas pu être envoyé. Réessayez dans quelques minutes.')}
                </p>
            )}

            <form onSubmit={submit} className="space-y-6 text-center">
                <Button disabled={processing} variant="secondary">
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    {t('Renvoyer le lien de vérification')}
                </Button>

                <TextLink href={route('logout')} method="post" className="mx-auto block text-sm">
                    {t('Se déconnecter')}
                </TextLink>
            </form>
        </AuthLayout>
    );
}
