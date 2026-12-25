import LanguageSwitcher from '@/components/language-switcher';
import { applyLocale, useLocale, useT } from '@/lib/i18n';
import { Link, usePage } from '@inertiajs/react';
import { MessageCircle, Phone } from 'lucide-react';
import { type PropsWithChildren } from 'react';

/** The platform's accent (the product's red), used only on the public site. */
export const ACCENT = '#C71618';

/** Main action button: steps up on hover, presses on click. */
export const primaryButton =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-md bg-[#C71618] px-5 text-sm font-semibold text-white shadow-sm transition hover:-translate-y-px hover:bg-[#a91214] hover:shadow-md focus-visible:ring-[3px] focus-visible:ring-[#C71618]/40 focus-visible:outline-none active:translate-y-0 active:scale-[0.98] motion-reduce:transition-none';

export const secondaryButton =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-md border bg-background px-5 text-sm font-semibold transition hover:-translate-y-px hover:border-foreground/30 hover:shadow-sm focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none active:translate-y-0 active:scale-[0.98] motion-reduce:transition-none';

const navLink =
    'relative inline-flex min-h-11 items-center text-sm text-muted-foreground transition-colors hover:text-foreground after:absolute after:inset-x-0 after:bottom-2.5 after:h-px after:origin-left after:scale-x-0 after:bg-current after:transition-transform hover:after:scale-x-100 rtl:after:origin-right';

/** Guide pages (PublicSiteController::GUIDES), linked from the footer. */
const GUIDES = [
    { slug: 'calcul-conges-payes-maroc', title: 'Calcul des congés payés au Maroc' },
    { slug: 'declaration-cnss-e-bds', title: 'Déclaration CNSS e-BDS' },
    { slug: 'jours-feries-maroc', title: 'Jours fériés au Maroc' },
];

/** Contact (9.9), shared by HandleInertiaRequests from config/site.php: null until set. */
export type SiteContact = { whatsapp: string | null; phone: string | null };

/** A wa.me link that opens a chat with the platform, with a first message ready. */
export const whatsappLink = (number: string, text: string) => `https://wa.me/${number}?text=${encodeURIComponent(text)}`;

/** The bare domain's pages: product name, sections, sign-in and "Créer mon espace". */
export default function SiteLayout({ children }: PropsWithChildren) {
    const t = useT();
    applyLocale(useLocale());
    const { name, siteContact } = usePage<{ name: string; siteContact: SiteContact }>().props;
    const greeting = t('Bonjour, j’ai une question sur :app.', { app: name });

    const wordmark = (
        <Link href={route('home')} className="inline-flex min-h-11 items-center gap-2.5 font-semibold">
            <span className="grid size-8 place-items-center rounded-md text-sm text-white" style={{ backgroundColor: ACCENT }} aria-hidden>
                {name.charAt(0)}
            </span>
            <span className="text-sm whitespace-nowrap sm:text-base">{name}</span>
        </Link>
    );

    return (
        <div className="bg-background text-foreground min-h-svh">
            <a
                href="#contenu"
                className="bg-background fixed start-4 top-4 z-50 -translate-y-20 rounded-md border px-4 py-2 text-sm focus:translate-y-0"
            >
                {t('Aller au contenu')}
            </a>
            <header className="bg-background/90 sticky top-0 z-40 border-b backdrop-blur">
                <nav className="mx-auto flex h-16 max-w-6xl items-center gap-6 px-5 md:px-8" aria-label={t('Navigation principale')}>
                    {wordmark}
                    <div className="ms-auto hidden items-center gap-6 md:flex">
                        <a href={`${route('home')}#modules`} className={navLink}>
                            {t('Modules')}
                        </a>
                        <a href={`${route('home')}#tarifs`} className={navLink}>
                            {t('Tarifs')}
                        </a>
                        <Link href={route('contact')} className={navLink}>
                            {t('Contact')}
                        </Link>
                        <Link href={route('login')} className={navLink}>
                            {t('Se connecter')}
                        </Link>
                    </div>
                    {siteContact.whatsapp && (
                        <a
                            href={whatsappLink(siteContact.whatsapp, greeting)}
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label={t('Nous écrire sur WhatsApp')}
                            title={t('Nous écrire sur WhatsApp')}
                            className="text-muted-foreground hover:text-foreground ms-auto grid size-11 shrink-0 place-items-center rounded-md transition-colors md:ms-0"
                        >
                            <MessageCircle className="size-5" aria-hidden />
                        </a>
                    )}
                    <Link
                        href={route('signup')}
                        className={`${primaryButton} ${siteContact.whatsapp ? '' : 'ms-auto'} whitespace-nowrap max-sm:px-3 max-sm:text-xs md:ms-0`}
                    >
                        {t('Créer mon espace')}
                    </Link>
                </nav>
            </header>

            <main id="contenu">{children}</main>

            <footer className="border-t">
                <div className="mx-auto flex max-w-6xl flex-col gap-6 px-5 py-10 md:flex-row md:items-center md:px-8">
                    {wordmark}
                    <div className="flex flex-wrap items-center gap-x-6 md:ms-auto">
                        <a href={`${route('home')}#modules`} className={navLink}>
                            {t('Modules')}
                        </a>
                        <a href={`${route('home')}#tarifs`} className={navLink}>
                            {t('Tarifs')}
                        </a>
                        <Link href={route('security')} className={navLink}>
                            {t('Sécurité et données')}
                        </Link>
                        <Link href={route('api.docs')} className={navLink}>
                            {t('API')}
                        </Link>
                        <Link href={route('terms')} className={navLink}>
                            {t('Conditions d’utilisation')}
                        </Link>
                        <Link href={route('contact')} className={navLink}>
                            {t('Contact')}
                        </Link>
                        {siteContact.phone && (
                            <a href={`tel:${siteContact.phone.replace(/[^\d+]/g, '')}`} className={`${navLink} gap-1.5`}>
                                <Phone className="size-4" aria-hidden />
                                <span dir="ltr">{siteContact.phone}</span>
                            </a>
                        )}
                        {siteContact.whatsapp && (
                            <a
                                href={whatsappLink(siteContact.whatsapp, greeting)}
                                target="_blank"
                                rel="noopener noreferrer"
                                className={`${navLink} gap-1.5`}
                            >
                                <MessageCircle className="size-4" aria-hidden />
                                {t('WhatsApp')}
                            </a>
                        )}
                        <Link href={route('login')} className={navLink}>
                            {t('Se connecter')}
                        </Link>
                        <LanguageSwitcher />
                    </div>
                </div>
                {/* Guides (9.10), in French: read by search engines and by HR people looking for the rules. */}
                <nav aria-label={t('Guides')} className="mx-auto max-w-6xl px-5 pb-6 md:px-8">
                    <ul className="flex flex-wrap gap-x-6 gap-y-1">
                        {GUIDES.map(({ slug, title }) => (
                            <li key={slug}>
                                <Link href={route('guides.show', slug)} className={navLink} lang="fr">
                                    {title}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
                <p className="text-muted-foreground mx-auto max-w-6xl px-5 pb-8 text-xs md:px-8">© {new Date().getFullYear()}</p>
            </footer>
        </div>
    );
}
