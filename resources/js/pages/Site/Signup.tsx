import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import SiteLayout, { ACCENT, primaryButton } from '@/layouts/site-layout';
import { intlLocale, useLocale, useT } from '@/lib/i18n';
import { useSingleAddress } from '@/lib/single-address';
import { Head, Link, useForm } from '@inertiajs/react';
import { Check, LoaderCircle, X } from 'lucide-react';
import { type FormEventHandler, type ReactNode, useEffect, useState } from 'react';

interface Props {
    domain: string;
    prices: { monthly: number; yearly: number };
}

type Cycle = 'monthly' | 'yearly';

/** "Atelier Fès & Fils" → "atelier-fes-fils" (what the address field suggests). */
function slugify(name: string): string {
    return name
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 40)
        .replace(/-+$/g, '');
}

type Availability = { slug: string; available: boolean; message: string | null } | null;

function Fieldset({ legend, children }: { legend: string; children: ReactNode }) {
    return (
        // The rule sits on a wrapper: on the fieldset itself it would cut through the legend.
        <div className="border-t pt-8 first:border-t-0 first:pt-0">
            <fieldset className="grid gap-5">
                <legend className="mb-5 text-lg font-semibold">{legend}</legend>
                {children}
            </fieldset>
        </div>
    );
}

export default function Signup({ domain, prices }: Props) {
    const t = useT();
    const locale = useLocale();
    const { data, setData, post, processing, errors } = useForm({
        company_name: '',
        slug: '',
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        billing_cycle: 'yearly' as Cycle,
        terms: false as boolean,
        privacy: false as boolean,
        website: '',
    });
    // The address follows the company name until the visitor types their own.
    const [slugTouched, setSlugTouched] = useState(false);
    const [availability, setAvailability] = useState<Availability>(null);
    const single = useSingleAddress();

    useEffect(() => {
        const slug = data.slug;
        if (single || slug.length < 3) {
            setAvailability(null);
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`${route('signup.check')}?slug=${encodeURIComponent(slug)}`, { signal: controller.signal, headers: { Accept: 'application/json' } })
                .then((response) => (response.ok ? response.json() : null))
                .then((result: Availability) => result && setAvailability(result))
                .catch(() => undefined);
        }, 350);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [data.slug, single]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('signup.store'), { preserveScroll: true });
    };

    const dh = (n: number) => `${new Intl.NumberFormat(intlLocale(locale)).format(n)} ${t('DH')}`;
    const slugState = availability && availability.slug === data.slug ? availability : null;

    return (
        <SiteLayout>
            <Head title={t('Créer mon espace')} />
            <section className="mx-auto grid max-w-6xl gap-12 px-5 py-16 md:px-8 lg:grid-cols-[1fr_1.4fr]">
                <div className="flex flex-col gap-4 lg:sticky lg:top-28 lg:self-start">
                    <h1 className="text-4xl font-semibold tracking-tight text-balance">{t('Créez l’espace de votre entreprise')}</h1>
                    <p className="text-muted-foreground text-lg">
                        {t('Vous en serez l’administrateur. Vous ajouterez ensuite vos employés, à la main ou depuis Excel.')}
                    </p>
                    <ul className="text-muted-foreground mt-2 grid gap-2 text-sm">
                        {[
                            single ? 'Votre espace à vous, à vos couleurs' : 'Votre adresse à vous, à vos couleurs',
                            'Les huit modules inclus',
                            'Payé par employé actif, au mois ou à l’année',
                        ].map((line) => (
                            <li key={line} className="flex items-center gap-2">
                                <Check className="size-4 shrink-0" style={{ color: ACCENT }} aria-hidden />
                                {t(line)}
                            </li>
                        ))}
                    </ul>
                </div>

                <form onSubmit={submit} className="bg-card grid gap-8 rounded-xl border p-6 md:p-8" noValidate>
                    <Fieldset legend={t('Votre entreprise')}>
                        <div className="grid gap-2">
                            <Label htmlFor="company_name">{t('Nom de l’entreprise')}</Label>
                            <Input
                                id="company_name"
                                required
                                autoFocus
                                autoComplete="organization"
                                value={data.company_name}
                                onChange={(e) => {
                                    setData((d) => ({ ...d, company_name: e.target.value, slug: slugTouched ? d.slug : slugify(e.target.value) }));
                                }}
                            />
                            <InputError message={errors.company_name ?? (single ? errors.slug : undefined)} />
                        </div>

                        {/* On one shared address there is none to choose: made from the name (SignUpRequest). */}
                        {!single && (
                            <div className="grid gap-2">
                                <Label htmlFor="slug">{t('Adresse de votre espace')}</Label>
                                <div className="flex items-center gap-2" dir="ltr">
                                    <Input
                                        id="slug"
                                        required
                                        autoComplete="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        maxLength={40}
                                        value={data.slug}
                                        aria-describedby="slug-status"
                                        onChange={(e) => {
                                            setSlugTouched(true);
                                            setData('slug', e.target.value.toLowerCase().replace(/\s+/g, '-'));
                                        }}
                                    />
                                    <span className="text-muted-foreground shrink-0 text-sm">.{domain}</span>
                                </div>
                                <p id="slug-status" className="min-h-5 text-sm" aria-live="polite">
                                    {!errors.slug && slugState?.available && (
                                        <span className="inline-flex items-center gap-1.5 text-green-700 dark:text-green-400">
                                            <Check className="size-4" aria-hidden />
                                            {t('Disponible : :address', { address: `${data.slug}.${domain}` })}
                                        </span>
                                    )}
                                    {!errors.slug && slugState && !slugState.available && (
                                        <span className="text-destructive inline-flex items-center gap-1.5">
                                            <X className="size-4" aria-hidden />
                                            {slugState.message}
                                        </span>
                                    )}
                                </p>
                                <InputError message={errors.slug} />
                            </div>
                        )}
                    </Fieldset>

                    <Fieldset legend={t('Votre compte administrateur')}>
                        <div className="grid gap-2">
                            <Label htmlFor="name">{t('Nom et prénom')}</Label>
                            <Input id="name" required autoComplete="name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="email">{t('Adresse e-mail professionnelle')}</Label>
                            <Input
                                id="email"
                                type="email"
                                required
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="password">{t('Mot de passe')}</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    required
                                    autoComplete="new-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                />
                                <InputError message={errors.password} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">{t('Confirmer le mot de passe')}</Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    required
                                    autoComplete="new-password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                />
                            </div>
                        </div>
                    </Fieldset>

                    <Fieldset legend={t('Votre formule')}>
                        <div className="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label={t('Votre formule')}>
                            {(['monthly', 'yearly'] as Cycle[]).map((cycle) => (
                                <label
                                    key={cycle}
                                    className={`flex cursor-pointer flex-col gap-1 rounded-lg border p-4 transition hover:-translate-y-0.5 hover:shadow-sm motion-reduce:transition-none ${
                                        data.billing_cycle === cycle ? 'border-[#C71618] ring-1 ring-[#C71618]' : ''
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="billing_cycle"
                                        value={cycle}
                                        checked={data.billing_cycle === cycle}
                                        onChange={() => setData('billing_cycle', cycle)}
                                        className="sr-only"
                                    />
                                    <span className="text-sm font-medium">{cycle === 'monthly' ? t('Paiement mensuel') : t('Paiement annuel')}</span>
                                    <span className="text-2xl font-semibold">{dh(prices[cycle])}</span>
                                    <span className="text-muted-foreground text-xs">{t('par employé actif et par mois')}</span>
                                </label>
                            ))}
                        </div>
                        <InputError message={errors.billing_cycle} />
                    </Fieldset>

                    <div className="grid gap-4 border-t pt-8">
                        <div className="flex items-start gap-3">
                            <Checkbox id="terms" checked={data.terms} onCheckedChange={(v) => setData('terms', v === true)} className="mt-0.5" />
                            <div className="grid gap-1">
                                <Label htmlFor="terms" className="leading-snug font-normal">
                                    {t('J’accepte les')}{' '}
                                    <a href={route('terms')} target="_blank" rel="noopener" className="underline underline-offset-2">
                                        {t('conditions d’utilisation')}
                                    </a>
                                </Label>
                                <InputError message={errors.terms} />
                            </div>
                        </div>
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="privacy"
                                checked={data.privacy}
                                onCheckedChange={(v) => setData('privacy', v === true)}
                                className="mt-0.5"
                            />
                            <div className="grid gap-1">
                                <Label htmlFor="privacy" className="leading-snug font-normal">
                                    {t('J’ai lu comment mes données et celles de mes employés sont traitées')} (
                                    <a href={`${route('terms')}#donnees`} target="_blank" rel="noopener" className="underline underline-offset-2">
                                        {t('loi 09-08')}
                                    </a>
                                    )
                                </Label>
                                <InputError message={errors.privacy} />
                            </div>
                        </div>
                    </div>

                    {/* Left empty by people; robots fill it. */}
                    <div className="hidden" aria-hidden>
                        <label htmlFor="website">Website</label>
                        <input
                            id="website"
                            tabIndex={-1}
                            autoComplete="off"
                            value={data.website}
                            onChange={(e) => setData('website', e.target.value)}
                        />
                    </div>

                    <button type="submit" className={`${primaryButton} w-full`} disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {t('Créer mon espace')}
                    </button>
                    <p className="text-muted-foreground text-center text-sm">
                        {t('Vous avez déjà un espace ?')}{' '}
                        <Link href={route('login')} className="underline underline-offset-2">
                            {t('Se connecter')}
                        </Link>
                    </p>
                </form>
            </section>
        </SiteLayout>
    );
}
