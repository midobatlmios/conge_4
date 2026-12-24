import { t } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

/** Sign-in on the bare domain: each company signs in on its own address (atlas.tadbir-rh.ma). */
export default function FindWorkspace({ domain }: { domain: string }) {
    const { data, setData, post, processing, errors } = useForm({ workspace: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('workspace.find'));
    };

    return (
        <AuthLayout title={t('Accéder à votre espace')} description={t('Chaque entreprise a sa propre adresse. Saisissez celle de la vôtre.')}>
            <Head title={t('Accéder à votre espace')} />

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-2">
                    <Label htmlFor="workspace">{t('Adresse de votre espace')}</Label>
                    <div className="flex items-center gap-2" dir="ltr">
                        <Input
                            id="workspace"
                            required
                            autoFocus
                            autoComplete="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            value={data.workspace}
                            onChange={(e) => setData('workspace', e.target.value)}
                            placeholder={t('votre-entreprise')}
                        />
                        <span className="text-muted-foreground shrink-0 text-sm">.{domain}</span>
                    </div>
                    <InputError message={errors.workspace} />
                </div>

                <Button type="submit" className="w-full" disabled={processing}>
                    {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                    {t('Continuer')}
                </Button>

                <div className="text-muted-foreground text-center text-sm">{t('Vous ne la connaissez pas ? Demandez-la à votre service RH.')}</div>
            </form>
        </AuthLayout>
    );
}
