import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Copy, Printer } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Props {
    enabled: boolean;
    /** The company requires it for this account. */
    required: boolean;
    /** Started, waiting for a first code. */
    setup: { qr: string; secret: string } | null;
    /** Only right after they were made. */
    recoveryCodes: string[] | null;
    codesLeft: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Double authentification', href: '/settings/two-factor' }];

/** A button that asks for the password before doing something sensitive. */
function PasswordAction({
    id,
    label,
    method,
    action,
    destructive = false,
    open: startsOpen = false,
}: {
    id: string;
    label: string;
    method: 'post' | 'delete';
    action: string;
    destructive?: boolean;
    open?: boolean;
}) {
    const [open, setOpen] = useState(startsOpen);
    const form = useForm({ password: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form[method](action, { preserveScroll: true, onFinish: () => form.reset(), onSuccess: () => setOpen(startsOpen) });
    };

    if (!open) {
        return (
            <Button type="button" variant="outline" onClick={() => setOpen(true)}>
                {label}
            </Button>
        );
    }

    return (
        <form onSubmit={submit} className="grid w-full gap-2">
            <Label htmlFor={id}>{t('Mot de passe actuel')}</Label>
            <div className="flex flex-wrap gap-2">
                <Input
                    id={id}
                    type="password"
                    required
                    autoFocus={!startsOpen}
                    autoComplete="current-password"
                    className="max-w-64"
                    value={form.data.password}
                    onChange={(e) => form.setData('password', e.target.value)}
                />
                <Button variant={destructive ? 'destructive' : 'default'} disabled={form.processing}>
                    {label}
                </Button>
                {!startsOpen && (
                    <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
                        {t('Annuler')}
                    </Button>
                )}
            </div>
            <InputError message={form.errors.password} />
        </form>
    );
}

function ConfirmSetup({ setup }: { setup: NonNullable<Props['setup']> }) {
    const { data, setData, post, processing, errors, reset } = useForm({ code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('two-factor.confirm'), { preserveScroll: true, onError: () => reset('code') });
    };

    return (
        <ol className="list-decimal space-y-6 ps-5 text-sm">
            <li className="space-y-3">
                <p>{t('Scannez ce code avec une application d’authentification (Google Authenticator, Microsoft Authenticator, Authy…).')}</p>
                <img src={setup.qr} alt={t('Code QR à scanner avec l’application')} className="h-48 w-48 rounded border bg-white p-1" />
                <p className="text-muted-foreground">
                    {t('Impossible de scanner ? Saisissez cette clé dans l’application :')}
                    <code dir="ltr" className="text-foreground mt-1 block font-mono break-words select-all">
                        {setup.secret}
                    </code>
                </p>
            </li>
            <li>
                <form onSubmit={submit} className="grid gap-2">
                    <Label htmlFor="code">{t('Entrez le code à 6 chiffres affiché par l’application')}</Label>
                    <div className="flex flex-wrap gap-2">
                        <Input
                            id="code"
                            dir="ltr"
                            required
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={7}
                            className="max-w-40 tracking-widest"
                            value={data.code}
                            onChange={(e) => setData('code', e.target.value)}
                        />
                        <Button disabled={processing}>{t('Activer')}</Button>
                    </div>
                    <InputError message={errors.code} />
                </form>
            </li>
        </ol>
    );
}

function RecoveryCodes({ codes }: { codes: string[] }) {
    const [copied, setCopied] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(codes.join('\n'));
            setCopied(true);
        } catch {
            // No clipboard access: the codes can still be selected or printed.
        }
    };

    return (
        <div role="status" className="space-y-3 rounded-lg border border-orange-500 p-4">
            <h3 className="font-medium">{t('Gardez ces codes de récupération')}</h3>
            <p className="text-muted-foreground text-sm">
                {t('Ils vous connectent si vous perdez votre téléphone. Chacun ne sert qu’une fois, et ils ne seront plus affichés.')}
            </p>
            <ul dir="ltr" className="grid grid-cols-2 gap-1 font-mono text-sm">
                {codes.map((code) => (
                    <li key={code}>{code}</li>
                ))}
            </ul>
            <div className="flex flex-wrap gap-2 print:hidden">
                <Button type="button" variant="outline" size="sm" onClick={copy}>
                    <Copy className="me-2 h-4 w-4" /> {copied ? t('Codes copiés') : t('Copier')}
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => window.print()}>
                    <Printer className="me-2 h-4 w-4" /> {t('Imprimer')}
                </Button>
            </div>
        </div>
    );
}

export default function TwoFactor({ enabled, required, setup, recoveryCodes, codesLeft }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Double authentification')} />

            <SettingsLayout>
                <div className="space-y-6">
                    <HeadingSmall
                        title={t('Double authentification')}
                        description={t('À la connexion, un code de votre téléphone est demandé en plus du mot de passe.')}
                    />

                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <Badge variant="outline" className={enabled ? 'border-green-600 text-green-700 dark:text-green-400' : ''}>
                            {enabled ? t('Activée') : t('Désactivée')}
                        </Badge>
                        {required && <span className="text-muted-foreground">{t('Demandée par votre entreprise.')}</span>}
                    </div>

                    {recoveryCodes && <RecoveryCodes codes={recoveryCodes} />}

                    {setup && <ConfirmSetup setup={setup} />}

                    {!enabled && !setup && (
                        <PasswordAction id="start-password" label={t('Commencer')} method="post" action={route('two-factor.start')} open />
                    )}

                    {enabled && (
                        <div className="space-y-4">
                            <p className={`text-sm ${codesLeft < 3 ? 'text-orange-700 dark:text-orange-400' : 'text-muted-foreground'}`}>
                                {t('Codes de récupération restants : :n.', { n: codesLeft })}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <PasswordAction
                                    id="codes-password"
                                    label={t('Créer de nouveaux codes')}
                                    method="post"
                                    action={route('two-factor.recovery-codes')}
                                />
                                {!required && (
                                    <PasswordAction
                                        id="disable-password"
                                        label={t('Désactiver')}
                                        method="delete"
                                        action={route('two-factor.destroy')}
                                        destructive
                                    />
                                )}
                            </div>
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
