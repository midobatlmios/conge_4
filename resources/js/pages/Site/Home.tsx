import SiteLayout, { ACCENT, primaryButton, secondaryButton } from '@/layouts/site-layout';
import { intlLocale, useLocale, useT } from '@/lib/i18n';
import { useSingleAddress } from '@/lib/single-address';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Briefcase,
    CalendarDays,
    Check,
    ChevronDown,
    Croissant,
    Download,
    FileSpreadsheet,
    FileText,
    Globe,
    Headset,
    Landmark,
    Languages,
    type LucideIcon,
    Palette,
    Scale,
    ScrollText,
    ShieldCheck,
    Smartphone,
    Stethoscope,
    Truck,
    UserCog,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';
import { type KeyboardEvent, type ReactNode, useRef, useState } from 'react';

interface Props {
    /** DH per active employee per month (config/billing.php). */
    prices: { monthly: number; yearly: number };
    /** The platform's domain, for the example address (votre-entreprise.domain). */
    domain: string;
    /** « Essayer la démo » (9.5): the public demo, signed in as RH; null until demo:refresh has run. */
    demoUrl: string | null;
}

/**
 * Screenshots of the demo company (Atlas Distribution, `demo:reset`) in
 * public/images/site, taken at 1440 x 900 (x1.5). To renew them, sign in as
 * admin@atlas-demo.test and capture the same pages. The `module-*` ones are pieces
 * of a screen (x2), from the app's own phone layout when they stand in a narrow tile.
 */
const SHOTS = {
    overview: { src: '/images/site/app-overview.jpg', width: 2160, height: 1350 },
    calendar: { src: '/images/site/calendrier.jpg', width: 1770, height: 1110 },
    attendance: { src: '/images/site/pointage.jpg', width: 1770, height: 1110 },
    planning: { src: '/images/site/planning.jpg', width: 1767, height: 1110 },
    indicators: { src: '/images/site/indicateurs.jpg', width: 1770, height: 1110 },
    reviews: { src: '/images/site/evaluations.jpg', width: 1770, height: 1110 },
    recruitment: { src: '/images/site/recrutement.jpg', width: 1770, height: 1110 },
    phone: { src: '/images/site/mobile.jpg', width: 780, height: 1688 },
    // The demo employee (employe@atlas-demo.test) at 390 x 844 (x2), for « Côté employé » (9.4).
    leaveRequest: { src: '/images/site/employe-demande.jpg', width: 780, height: 1688 },
    clockIn: { src: '/images/site/employe-pointage.jpg', width: 780, height: 1688 },
    payslips: { src: '/images/site/employe-bulletins.jpg', width: 780, height: 1688 },
    skills: { src: '/images/site/module-competences.jpg', width: 1676, height: 830 },
    skillsPhone: { src: '/images/site/module-competences-mobile.jpg', width: 648, height: 618 },
    expenses: { src: '/images/site/module-frais.jpg', width: 602, height: 570 },
    loans: { src: '/images/site/module-prets.jpg', width: 622, height: 628 },
    departure: { src: '/images/site/module-departs.jpg', width: 1412, height: 676 },
    departurePhone: { src: '/images/site/module-departs-mobile.jpg', width: 602, height: 678 },
    health: { src: '/images/site/module-sante.jpg', width: 1412, height: 612 },
    healthPhone: { src: '/images/site/module-sante-mobile.jpg', width: 602, height: 528 },
    equipment: { src: '/images/site/module-materiel.jpg', width: 602, height: 568 },
};

type Shot = (typeof SHOTS)[keyof typeof SHOTS];

/** A screenshot of the app in a browser window, at the company's own address. */
function BrowserFrame({ shot, address, alt, eager = false }: { shot: Shot; address: string; alt: string; eager?: boolean }) {
    return (
        <div className="bg-card overflow-hidden rounded-xl border shadow-2xl shadow-black/10">
            <div className="bg-muted/60 flex items-center gap-2 border-b px-4 py-2.5" aria-hidden>
                <span className="size-2.5 rounded-full bg-[#ff5f57]" />
                <span className="size-2.5 rounded-full bg-[#febc2e]" />
                <span className="size-2.5 rounded-full bg-[#28c840]" />
                <span className="bg-background text-muted-foreground mx-auto rounded px-3 py-0.5 font-mono text-[11px]" dir="ltr">
                    {address}
                </span>
            </div>
            <img
                src={shot.src}
                width={shot.width}
                height={shot.height}
                alt={alt}
                loading={eager ? 'eager' : 'lazy'}
                decoding="async"
                className="block h-auto w-full"
            />
        </div>
    );
}

/** The employee's screen on a phone: clocking in and the leave balance. */
function PhoneFrame({ alt, shot = SHOTS.phone, className = '' }: { alt: string; shot?: Shot; className?: string }) {
    return (
        <div className={`w-40 rounded-[1.75rem] border-4 border-neutral-900 bg-neutral-900 shadow-2xl shadow-black/25 sm:w-48 ${className}`}>
            <img
                src={shot.src}
                width={shot.width}
                height={shot.height}
                alt={alt}
                loading="lazy"
                decoding="async"
                className="block aspect-[390/700] w-full rounded-[1.4rem] object-cover object-top"
            />
        </div>
    );
}

/** A line of a list, with the site's check mark. */
function CheckedItem({ children }: { children: ReactNode }) {
    return (
        <li className="flex items-start gap-3">
            <span
                className="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full"
                style={{ backgroundColor: `${ACCENT}14`, color: ACCENT }}
                aria-hidden
            >
                <Check className="size-3.5" strokeWidth={3} />
            </span>
            <span>{children}</span>
        </li>
    );
}

/** One module: what it does in a few lines, next to the real screen. */
function Feature({
    id,
    eyebrow,
    title,
    text,
    points,
    picture,
    reverse = false,
}: {
    id?: string;
    eyebrow: string;
    title: string;
    text: string;
    points: string[];
    picture: ReactNode;
    reverse?: boolean;
}) {
    return (
        <section id={id} className="scroll-mt-16 border-t">
            <div
                className={`mx-auto grid max-w-6xl items-center gap-12 px-5 py-20 md:px-8 md:py-28 lg:gap-16 ${
                    reverse ? 'lg:grid-cols-[1.15fr_0.85fr]' : 'lg:grid-cols-[0.85fr_1.15fr]'
                }`}
            >
                <div className={reverse ? 'lg:order-2' : ''}>
                    <span className="text-sm font-semibold" style={{ color: ACCENT }}>
                        {eyebrow}
                    </span>
                    <h2 className="mt-3 text-3xl font-semibold tracking-tight text-balance md:text-4xl">{title}</h2>
                    <p className="text-muted-foreground mt-4 text-lg text-pretty">{text}</p>
                    <ul className="mt-8 grid gap-3.5">
                        {points.map((point) => (
                            <CheckedItem key={point}>{point}</CheckedItem>
                        ))}
                    </ul>
                </div>
                <div className={reverse ? 'lg:order-1' : ''}>{picture}</div>
            </div>
        </section>
    );
}

/** "Your own space": the sign-in page at the company's address, in its colors. */
function SpacePreview({ domain }: { domain: string }) {
    const t = useT();
    const color = '#1D4E89';

    return (
        <div className="bg-card overflow-hidden rounded-xl border shadow-xl shadow-black/5" aria-hidden>
            <div className="bg-muted/60 border-b px-4 py-2.5 text-center">
                <span className="bg-background text-muted-foreground rounded px-3 py-0.5 font-mono text-[11px]" dir="ltr">
                    atlas.{domain}
                </span>
            </div>
            <div className="h-1" style={{ backgroundColor: color }} />
            <div className="mx-auto flex max-w-xs flex-col items-center gap-3 px-6 py-10">
                <span className="grid size-12 place-items-center rounded-lg text-lg font-semibold text-white" style={{ backgroundColor: color }}>
                    AD
                </span>
                <span className="text-sm font-semibold" style={{ color }}>
                    Atlas Distribution · {t('Espace RH')}
                </span>
                <span className="bg-background text-muted-foreground mt-3 w-full rounded-md border px-3 py-2 text-xs">{t('Adresse e-mail')}</span>
                <span className="bg-background text-muted-foreground w-full rounded-md border px-3 py-2 text-xs">{t('Mot de passe')}</span>
                <span className="w-full rounded-md py-2 text-center text-xs font-medium text-white" style={{ backgroundColor: color }}>
                    {t('Se connecter')}
                </span>
            </div>
        </div>
    );
}

/** The same on one shared address, where sign-in is common: the company's careers page, in its colors. */
function CareersPreview({ domain }: { domain: string }) {
    const t = useT();
    const color = '#1D4E89';

    return (
        <div className="bg-card overflow-hidden rounded-xl border shadow-xl shadow-black/5" aria-hidden>
            <div className="bg-muted/60 border-b px-4 py-2.5 text-center">
                <span
                    className="bg-background text-muted-foreground inline-block max-w-full truncate rounded px-3 py-0.5 font-mono text-[11px]"
                    dir="ltr"
                >
                    {domain}/carrieres
                </span>
            </div>
            <div className="h-1" style={{ backgroundColor: color }} />
            <div className="flex items-center gap-3 border-b px-6 py-4">
                <span className="grid size-10 place-items-center rounded-lg text-sm font-semibold text-white" style={{ backgroundColor: color }}>
                    AD
                </span>
                <span className="text-sm font-semibold" style={{ color }}>
                    Atlas Distribution · {t('Carrières')}
                </span>
            </div>
            <div className="grid gap-3 px-6 py-6">
                {[
                    { title: 'Responsable logistique', detail: 'CDI · Casablanca' },
                    { title: 'Comptable', detail: 'CDD · Rabat' },
                ].map((offer) => (
                    <span key={offer.title} className="grid gap-1 rounded-md border px-4 py-3 text-xs">
                        <span className="text-sm font-medium">{offer.title}</span>
                        <span className="text-muted-foreground">{offer.detail}</span>
                    </span>
                ))}
            </div>
        </div>
    );
}

function Pricing({ prices }: { prices: Props['prices'] }) {
    const t = useT();
    const locale = useLocale();
    const [cycle, setCycle] = useState<'monthly' | 'yearly'>('yearly');
    const [employees, setEmployees] = useState(25);

    const count = Math.min(Math.max(Math.round(employees) || 0, 1), 1000);
    const perEmployee = prices[cycle];
    const perMonth = count * perEmployee;
    const perYear = perMonth * 12;
    const saving = count * (prices.monthly - prices.yearly) * 12;
    const dh = (n: number) => `${new Intl.NumberFormat(intlLocale(locale)).format(n)} ${t('DH')}`;

    const cycles = [
        { value: 'monthly' as const, label: t('Paiement mensuel') },
        { value: 'yearly' as const, label: t('Paiement annuel') },
    ];

    return (
        <div className="grid gap-8 lg:grid-cols-2">
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                {cycles.map((c) => (
                    <button
                        key={c.value}
                        type="button"
                        onClick={() => setCycle(c.value)}
                        aria-pressed={cycle === c.value}
                        className={`bg-card flex flex-col items-start gap-2 rounded-xl border p-6 text-start transition hover:-translate-y-0.5 hover:shadow-md motion-reduce:transition-none ${
                            cycle === c.value ? 'border-[#C71618] ring-1 ring-[#C71618]' : ''
                        }`}
                    >
                        <span className="text-muted-foreground text-sm font-medium">{c.label}</span>
                        <span className="text-4xl font-semibold tracking-tight">{dh(prices[c.value])}</span>
                        <span className="text-muted-foreground text-sm">{t('par employé actif et par mois')}</span>
                        {c.value === 'yearly' && (
                            <span className="mt-1 rounded-full px-2.5 py-0.5 text-xs font-medium text-white" style={{ backgroundColor: ACCENT }}>
                                {t(':percent % de moins, payé en une fois', {
                                    percent: Math.round((1 - prices.yearly / prices.monthly) * 100),
                                })}
                            </span>
                        )}
                    </button>
                ))}
                <ul className="text-muted-foreground grid gap-2 text-sm sm:col-span-2 lg:col-span-1 xl:col-span-2">
                    {['Tous les modules inclus', 'Seuls les employés actifs du mois comptent', 'Pas de frais d’installation'].map((line) => (
                        <li key={line} className="flex items-center gap-2">
                            <Check className="size-4 shrink-0" style={{ color: ACCENT }} aria-hidden />
                            {t(line)}
                        </li>
                    ))}
                </ul>
            </div>

            <div className="bg-card flex flex-col gap-6 rounded-xl border p-6 md:p-8">
                <div className="grid gap-3">
                    <label htmlFor="employees" className="text-sm font-medium">
                        {t('Nombre d’employés')}
                    </label>
                    <div className="flex items-center gap-4">
                        <input
                            type="range"
                            min={1}
                            max={300}
                            value={Math.min(count, 300)}
                            onChange={(e) => setEmployees(Number(e.target.value))}
                            className="h-11 flex-1 accent-[#C71618]"
                            aria-label={t('Nombre d’employés')}
                        />
                        <input
                            id="employees"
                            type="number"
                            min={1}
                            max={1000}
                            inputMode="numeric"
                            value={employees}
                            onChange={(e) => setEmployees(Number(e.target.value))}
                            className="border-input bg-background h-11 w-24 rounded-md border px-3 text-end text-sm"
                        />
                    </div>
                </div>

                <dl className="grid gap-4 sm:grid-cols-2" aria-live="polite">
                    <div className="bg-muted/40 rounded-lg border p-4">
                        <dt className="text-muted-foreground text-sm">{t('Par mois')}</dt>
                        <dd className="mt-1 text-2xl font-semibold tracking-tight">{dh(perMonth)}</dd>
                    </div>
                    <div className="bg-muted/40 rounded-lg border p-4">
                        <dt className="text-muted-foreground text-sm">{cycle === 'yearly' ? t('Payé pour l’année') : t('Sur un an')}</dt>
                        <dd className="mt-1 text-2xl font-semibold tracking-tight">{dh(perYear)}</dd>
                    </div>
                </dl>

                <p className="text-sm">
                    {cycle === 'yearly'
                        ? t('En annuel, vous économisez :amount par an.', { amount: dh(saving) })
                        : t('En passant à l’annuel, vous économiseriez :amount par an.', { amount: dh(saving) })}
                </p>

                <Link href={route('signup')} className={`${primaryButton} mt-auto w-full`}>
                    {t('Créer mon espace')}
                </Link>
            </div>
        </div>
    );
}

/** Excel or the app (9.3): each line of the app's column is a working feature; no competitor named. */
const COMPARISON: { topic: string; excel: string; app: string }[] = [
    {
        topic: 'Soldes de congé',
        excel: 'Recalculés à la main, avec le risque d’une formule cassée.',
        app: 'Calculés pour chacun : 1,5 jour par mois, ancienneté, jours fériés exclus.',
    },
    { topic: 'CNSS', excel: 'Le fichier de déclaration est préparé à part.', app: 'Le fichier e-BDS du mois est tiré des bulletins de paie.' },
    {
        topic: 'Validations',
        excel: 'Par e-mail ou sur papier ; il faut relancer.',
        app: 'Le manager donne son avis, les RH décident ; chacun est prévenu.',
    },
    {
        topic: 'Historique',
        excel: 'Dispersé entre les versions du fichier.',
        app: 'Chaque demande garde ses étapes : qui, quand, pourquoi.',
    },
    {
        topic: 'Téléphone',
        excel: 'Peu pratique sur un petit écran.',
        app: 'L’employé demande ses congés et pointe depuis son téléphone.',
    },
    {
        topic: 'Droits d’accès',
        excel: 'Qui ouvre le fichier voit souvent tout.',
        app: 'Chacun voit ce que son rôle permet, et les consultations sont notées.',
    },
    { topic: 'Prix', excel: 'Déjà installé sur vos postes.', app: ':monthly DH par employé et par mois.' },
];

/** Named tools (9.2): each one matches a working feature of the app. */
const TOOLS: { icon: LucideIcon; name: string; text: string }[] = [
    { icon: Landmark, name: 'e-BDS · Damancom', text: 'Le fichier de déclaration CNSS du mois, au format e-BDS, à déposer sur Damancom.' },
    {
        icon: FileSpreadsheet,
        name: 'Excel',
        text: 'Vos employés importés depuis un modèle Excel ; pointages, récapitulatif de paie et indicateurs exportés en Excel.',
    },
    { icon: FileText, name: 'PDF', text: 'Bulletins de paie et attestations de travail ou de salaire, à votre en-tête.' },
    {
        icon: CalendarDays,
        name: 'Outlook · Google Agenda',
        text: 'Chacun voit ses congés dans son agenda, et le manager ceux de son équipe, par un lien d’abonnement (iCal).',
    },
];

/**
 * « Les autres modules » (9.11): each one opens a working page (`route`, checked by
 * PublicSiteTest) and shows a piece of that page. `phone` takes over on phones,
 * where the wide piece could not be read.
 */
const MODULES: {
    name: string;
    text: string;
    route: string;
    shot: keyof typeof SHOTS;
    alt: string;
    phone?: { shot: keyof typeof SHOTS; alt?: string };
}[] = [
    {
        name: 'Formation et compétences',
        text: 'Le plan de l’année avec son budget et ses sessions, les besoins notés en entretien annuel, et le niveau de chacun dans chaque compétence.',
        route: 'admin.skills.index',
        shot: 'skills',
        alt: 'Matrice des compétences : le niveau de chaque employé, de débutant à expert',
        phone: { shot: 'skillsPhone' },
    },
    {
        name: 'Notes de frais',
        text: 'L’employé joint la photo du justificatif, son responsable puis les RH valident. Le montant accepté s’ajoute au bulletin suivant.',
        route: 'admin.expenses.manage',
        shot: 'expenses',
        alt: 'Deux notes de frais en attente : une chez les RH, une chez le responsable',
    },
    {
        name: 'Prêts et avances',
        text: 'Retenus sur les bulletins jusqu’au remboursement complet. Pour un prêt, la retenue ne dépasse jamais un dixième du salaire net.',
        route: 'admin.loans.index',
        shot: 'loans',
        alt: 'Le prêt d’un employé : part déjà remboursée et reste à rembourser',
    },
    {
        name: 'Arrivées et départs',
        text: 'Les tâches de chacun à l’arrivée comme au départ. Le solde de tout compte est calculé ; le certificat de travail et le reçu sortent en PDF.',
        route: 'admin.lifecycle.index',
        shot: 'departure',
        alt: 'Solde de tout compte : salaire au prorata, congés non pris, prime et total',
        phone: { shot: 'departurePhone', alt: 'Liste de départ : qui fait quoi avant le dernier jour' },
    },
    {
        name: 'Santé au travail',
        text: 'Les visites médicales à prévoir, par date, et les étapes à suivre après un accident du travail. L’aptitude est notée, jamais un diagnostic.',
        route: 'admin.health.index',
        shot: 'health',
        alt: 'Visites médicales à prévoir : une en retard, une avant la fin du mois, une avec rendez-vous',
        phone: { shot: 'healthPhone' },
    },
    {
        name: 'Matériel',
        text: 'Qui a quel ordinateur, badge ou véhicule, et depuis quand, avec un bon de remise à signer. La liste de départ attend que tout soit rendu.',
        route: 'admin.equipment.index',
        shot: 'equipment',
        alt: 'Matériel remis : le badge d’un employé qui a quitté l’entreprise, et les clés de l’entrepôt',
    },
];

/** Smaller features, named only; `route` as above. */
const ALSO_INCLUDED: { name: string; route: string }[] = [
    { name: 'Contrats et documents, avec un rappel avant l’échéance', route: 'admin.overview' },
    { name: 'Attestations vérifiables par QR code', route: 'attestations.verify' },
    { name: 'Retraite complémentaire (CIMR) et mutuelle', route: 'admin.benefits.index' },
    { name: 'Dossiers disciplinaires, vus des RH et de l’administrateur seulement', route: 'admin.discipline.index' },
    { name: 'Couverture des équipes et prévision des absences', route: 'admin.coverage.index' },
    { name: 'Organigramme de l’entreprise', route: 'org-chart' },
];

/** A piece of a real screen (x2), at about the size it has in the app: readable, never blurred. */
function ScreenPiece({ shot, alt, className = '' }: { shot: Shot; alt: string; className?: string }) {
    return (
        <img
            src={shot.src}
            width={shot.width}
            height={shot.height}
            alt={alt}
            loading="lazy"
            decoding="async"
            className={`mx-auto h-auto w-full rounded-lg border shadow-sm ${className}`}
            style={{ maxWidth: shot.width * 0.55 }}
        />
    );
}

/** Wide and narrow tiles in turn: 2 + 1, 1 + 2, 2 + 1. On tablets the last one lies on its side, so no hole is left. */
function ModuleTiles() {
    const t = useT();

    return (
        <ul className="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {MODULES.map(({ name, text, shot, alt, phone }) => (
                <li
                    key={name}
                    className={`bg-muted/40 flex flex-col gap-6 rounded-xl border p-5 sm:p-6 ${
                        phone
                            ? 'md:col-span-2'
                            : 'md:max-lg:last:col-span-2 md:max-lg:last:flex-row md:max-lg:last:items-center md:max-lg:last:*:flex-1'
                    }`}
                >
                    <div>
                        <h3 className="text-lg font-semibold">{t(name)}</h3>
                        <p className="text-muted-foreground mt-1.5 text-sm text-pretty">{t(text)}</p>
                    </div>
                    <div className="mt-auto">
                        {phone && <ScreenPiece shot={SHOTS[phone.shot]} alt={t(phone.alt ?? alt)} className="sm:hidden" />}
                        <ScreenPiece shot={SHOTS[shot]} alt={t(alt)} className={phone ? 'max-sm:hidden' : ''} />
                    </div>
                </li>
            ))}
        </ul>
    );
}

/**
 * « Pour votre secteur » (9.7): one real need per sector, met by a feature that
 * exists (`route`, checked by PublicSiteTest), shown on its real screen.
 */
const SECTORS: {
    id: string;
    sector: string;
    icon: LucideIcon;
    need: string;
    text: string;
    points: string[];
    route: string;
    shot: 'attendance' | 'calendar' | 'clockIn' | 'reviews';
    path: string;
    alt: string;
}[] = [
    {
        id: 'distribution',
        sector: 'Distribution',
        icon: Truck,
        need: 'Savoir dès le matin qui manque au dépôt',
        text: 'Chauffeurs, magasiniers et préparateurs pointent depuis leur téléphone. La page Pointage montre qui est arrivé, qui est en retard et qui n’a pas encore pointé, département par département.',
        points: ['Plusieurs dépôts : chaque site a ses propres jours fériés.', 'Récapitulatif du mois exporté en Excel pour la paie.'],
        route: 'admin.attendance.index',
        shot: 'attendance',
        path: '/admin/attendance',
        alt: 'Pointage du jour : présents, retards et employés pas encore pointés',
    },
    {
        id: 'clinique',
        sector: 'Clinique',
        icon: Stethoscope,
        need: 'Ne jamais laisser un service sans personnel',
        text: 'Avant d’accepter un congé, les RH voient sur le calendrier qui est déjà absent dans le service ces jours-là.',
        points: [
            'Calendrier filtré par service, demandes en attente comprises.',
            'Arrêts maladie déclarés avec leur certificat, et le rappel du dossier CNSS à déposer.',
        ],
        route: 'calendar',
        shot: 'calendar',
        path: '/calendrier',
        alt: 'Calendrier des absences du mois : congés acceptés et en attente, par employé',
    },
    {
        id: 'boulangerie',
        sector: 'Boulangerie',
        icon: Croissant,
        need: 'Des équipes qui commencent avant l’aube',
        text: 'Vous réglez vos horaires une fois, même pour un début à 4 h. Chacun pointe sur son téléphone, sans badgeuse à installer.',
        points: [
            'Heures au-delà de l’horaire à +25 %, ou +50 % entre 21 h et 6 h.',
            'Le dimanche et les jours fériés, toutes les heures à +50 % (+100 % la nuit), reprises dans la paie.',
        ],
        route: 'attendance.clock-in',
        shot: 'clockIn',
        path: '/pointage',
        alt: 'Page « Mes pointages » sur téléphone : bouton « Pointer le départ » et heures du mois',
    },
    {
        id: 'conseil',
        sector: 'Conseil',
        icon: Briefcase,
        need: 'Faire progresser vos consultants, objectifs à l’appui',
        text: 'Chaque année : auto-évaluation, avis du responsable, commentaire de l’employé, puis clôture par les RH, avec les objectifs de l’année suivante.',
        points: [
            'Objectifs pondérés, notés sur quatre niveaux.',
            'Une recommandation d’augmentation ou de promotion devient une évolution de carrière en un clic.',
        ],
        route: 'admin.reviews.index',
        shot: 'reviews',
        path: '/admin/reviews',
        alt: 'Campagne d’entretiens annuels : étapes et recommandations des responsables',
    },
];

/** Sector tabs (9.7): a WAI-ARIA tablist, arrow keys move between sectors. */
function SectorTabs({ address }: { address: (path: string) => string }) {
    const t = useT();
    const [active, setActive] = useState(0);
    const tabs = useRef<(HTMLButtonElement | null)[]>([]);
    const sector = SECTORS[active];

    const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
        const rtl = document.documentElement.dir === 'rtl';
        const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -active, End: SECTORS.length - 1 - active }[event.key];
        if (step === undefined) {
            return;
        }
        event.preventDefault();
        const next = (active + step + SECTORS.length) % SECTORS.length;
        setActive(next);
        tabs.current[next]?.focus();
    };

    return (
        <>
            <div role="tablist" aria-label={t('Secteurs')} onKeyDown={onKeyDown} className="mt-10 flex flex-wrap gap-2">
                {SECTORS.map(({ id, sector: name, icon: Icon }, i) => (
                    <button
                        key={id}
                        ref={(el) => {
                            tabs.current[i] = el;
                        }}
                        type="button"
                        role="tab"
                        id={`secteur-${id}`}
                        aria-selected={i === active}
                        aria-controls="secteur-panneau"
                        tabIndex={i === active ? 0 : -1}
                        onClick={() => setActive(i)}
                        className={`inline-flex items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none ${
                            i === active ? 'text-white' : 'bg-card hover:bg-muted'
                        }`}
                        style={i === active ? { backgroundColor: ACCENT, borderColor: ACCENT } : undefined}
                    >
                        <Icon className="size-4" aria-hidden />
                        {t(name)}
                    </button>
                ))}
            </div>
            <div
                role="tabpanel"
                id="secteur-panneau"
                aria-labelledby={`secteur-${sector.id}`}
                tabIndex={0}
                className="mt-10 grid items-center gap-10 rounded-2xl focus-visible:ring-2 focus-visible:outline-none lg:grid-cols-[0.85fr_1.15fr] lg:gap-16"
            >
                <div>
                    <h3 className="text-2xl font-semibold tracking-tight text-balance">{t(sector.need)}</h3>
                    <p className="text-muted-foreground mt-4 text-lg text-pretty">{t(sector.text)}</p>
                    <ul className="mt-6 grid gap-3">
                        {sector.points.map((point) => (
                            <CheckedItem key={point}>{t(point)}</CheckedItem>
                        ))}
                    </ul>
                </div>
                <div className={sector.shot === 'clockIn' ? 'flex justify-center' : ''}>
                    {sector.shot === 'clockIn' ? (
                        <PhoneFrame shot={SHOTS.clockIn} alt={t(sector.alt)} className="!w-52 sm:!w-60" />
                    ) : (
                        <BrowserFrame shot={SHOTS[sector.shot]} address={address(sector.path)} alt={t(sector.alt)} />
                    )}
                </div>
            </div>
        </>
    );
}

/** Côté employé (9.4): three things an employee does from the phone, each with its real screen. */
const EMPLOYEE_SCREENS: { shot: 'leaveRequest' | 'clockIn' | 'payslips'; title: string; text: string; alt: string }[] = [
    {
        shot: 'leaveRequest',
        title: 'Demander un congé',
        text: 'Les dates choisies, le nombre de jours se calcule seul, hors week-ends et jours fériés.',
        alt: 'Formulaire de demande de congé sur téléphone : congé annuel de 5 jours en janvier',
    },
    {
        shot: 'clockIn',
        title: 'Pointer',
        text: 'L’arrivée et le départ en un geste, avec les heures et les retards du mois.',
        alt: 'Page « Mes pointages » sur téléphone : bouton « Pointer le départ » et heures du mois',
    },
    {
        shot: 'payslips',
        title: 'Retrouver ses bulletins',
        text: 'Chaque bulletin validé par les RH, en PDF, à tout moment.',
        alt: 'Page « Mes bulletins de paie » sur téléphone : trois mois, chacun en PDF',
    },
];

const ROLES: { icon: LucideIcon; title: string; text: string }[] = [
    { icon: UserRound, title: 'Employé', text: 'Demande ses congés, pointe, suit son solde et retrouve ses bulletins de paie.' },
    { icon: Users, title: 'Manager', text: 'Donne son avis sur les demandes de son équipe, voit qui est absent et mène les entretiens annuels.' },
    { icon: Briefcase, title: 'RH', text: 'Décide des congés, tient les dossiers et les contrats, recrute et lance les campagnes d’évaluation.' },
    { icon: Wallet, title: 'Paie', text: 'Prépare les bulletins du mois, le journal de paie et le fichier e-BDS pour la CNSS.' },
    { icon: UserCog, title: 'Administrateur', text: 'Règle l’entreprise, les sites, les jours fériés, les droits de chacun et l’abonnement.' },
];

const FAQ: { q: string; a: string }[] = [
    {
        q: 'Combien de temps faut-il pour démarrer ?',
        a: 'Créer l’espace prend quelques minutes. Importez ensuite vos employés depuis un fichier Excel : chacun reçoit une invitation par e-mail pour choisir son mot de passe.',
    },
    {
        q: 'Nous démarrons en cours d’année : que deviennent les soldes de congé ?',
        a: 'Dans le fichier d’import, indiquez pour chacun les jours reportés de l’an dernier et les congés déjà pris depuis le 1er janvier. L’application ajoute les jours acquis depuis le début de l’année (1,5 par mois, plus l’ancienneté) : une entreprise qui démarre en juin retrouve le solde de chaque employé dès le premier jour.',
    },
    {
        q: 'Les soldes de congé suivent-ils le Code du travail ?',
        a: 'Oui : 1,5 jour par mois de travail, plus les jours d’ancienneté ; les week-ends et les jours fériés ne sont pas décomptés. Les congés exceptionnels (mariage, naissance, décès) et la maladie sont comptés à part.',
    },
    {
        q: 'Qui voit les données de mes employés ?',
        a: 'Chacun ne voit que ce que son rôle permet. Les consultations de données personnelles sont inscrites dans un registre, et notre support n’entre dans votre espace que si un administrateur l’autorise, pour une durée limitée et en lecture seule.',
    },
    {
        q: 'Puis-je passer du paiement mensuel à l’annuel ?',
        a: 'Oui, depuis la page Abonnement. Le changement s’applique au prochain renouvellement, sans frais.',
    },
    {
        q: 'Que se passe-t-il si j’arrête ?',
        a: 'Vous téléchargez toutes vos données dans un fichier ZIP, puis vous fermez l’espace. Elles sont supprimées 30 jours plus tard ; d’ici là, vous pouvez changer d’avis.',
    },
    {
        q: 'Mes employés peuvent-ils utiliser l’application en arabe ?',
        a: 'Oui. Chaque utilisateur choisit le français, l’arabe ou l’anglais ; les documents officiels (attestations, bulletins) restent en français.',
    },
];

export default function Home({ prices, domain, demoUrl }: Props) {
    const t = useT();
    const { name } = usePage<{ name: string }>().props;
    const sectionHead = 'max-w-2xl text-3xl font-semibold tracking-tight text-balance md:text-4xl';
    const single = useSingleAddress();
    const address = (path: string) => `${single ? '' : 'atlas.'}${domain}${path}`;

    return (
        <SiteLayout>
            <Head title={t('Logiciel RH pour les PME marocaines')}>
                <meta
                    name="description"
                    content={t(
                        'Congés, pointage, planning, paie, recrutement, formation et évaluations dans un seul espace à votre nom. 50 DH par employé et par mois.',
                    )}
                />
                <meta property="og:title" content={t('Toute la gestion RH des PME marocaines, dans un seul espace')} />
                <meta property="og:image" content="/images/site/app-overview.jpg" />
            </Head>

            {/* Hero: what is sold, to whom, the price, then the app itself. */}
            <section className="relative overflow-hidden">
                <div
                    className="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[38rem] bg-[radial-gradient(60%_60%_at_50%_0%,rgba(199,22,24,0.09),transparent_70%)]"
                    aria-hidden
                />
                <div className="mx-auto flex max-w-6xl flex-col items-center px-5 pt-16 text-center md:px-8 md:pt-20">
                    <div className="flex flex-col items-center gap-6 transition duration-700 ease-out motion-reduce:transition-none starting:translate-y-3 starting:opacity-0">
                        <span className="bg-card text-muted-foreground inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs sm:text-sm">
                            <span className="size-1.5 rounded-full" style={{ backgroundColor: ACCENT }} aria-hidden />
                            {t('Logiciel RH en ligne pour les entreprises au Maroc')}
                        </span>
                        <h1 className="max-w-4xl text-4xl font-semibold tracking-tight text-balance md:text-6xl rtl:leading-[1.3]">
                            {t('Toute la gestion RH des PME marocaines, dans un seul espace')}
                        </h1>
                        <p className="text-muted-foreground max-w-2xl text-lg text-pretty md:text-xl">
                            {t(
                                'Vos employés demandent leurs congés et pointent depuis leur téléphone. Les managers valident, les RH préparent la paie et le fichier CNSS.',
                            )}
                        </p>
                        <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                            <Link href={route('signup')} className={primaryButton}>
                                {t('Créer mon espace')}
                            </Link>
                            {demoUrl ? (
                                <a href={demoUrl} className={secondaryButton}>
                                    {t('Essayer la démo')}
                                </a>
                            ) : (
                                <a href="#tarifs" className={secondaryButton}>
                                    {t('Calculer mon tarif')}
                                </a>
                            )}
                        </div>
                        {demoUrl && (
                            <p className="text-muted-foreground -mt-2 text-sm">{t('Sans inscription : une entreprise fictive, en lecture seule.')}</p>
                        )}
                        <p className="text-muted-foreground text-sm">
                            {t(':monthly DH par employé et par mois, :yearly DH en payant l’année.', {
                                monthly: prices.monthly,
                                yearly: prices.yearly,
                            })}
                        </p>
                    </div>

                    <div className="relative mt-14 w-full transition delay-150 duration-700 ease-out motion-reduce:transition-none md:mt-16 starting:translate-y-6 starting:opacity-0">
                        <BrowserFrame
                            shot={SHOTS.overview}
                            address={address('/admin/overview')}
                            alt={t('Vue d’ensemble des RH : absents du jour, demandes à traiter, dossiers CNSS et contrats à suivre')}
                            eager
                        />
                        <PhoneFrame
                            alt={t('L’espace employé sur téléphone : pointage du jour et solde de congés')}
                            className="absolute end-3 -bottom-6 hidden sm:block md:end-8 lg:-end-6"
                        />
                    </div>
                </div>

                {/* What is built in for Morocco. */}
                <ul className="mx-auto mt-20 grid max-w-6xl gap-x-8 gap-y-6 px-5 pb-16 sm:grid-cols-2 md:px-8 lg:grid-cols-4">
                    {[
                        { icon: Scale, title: 'Code du travail', text: 'Soldes, ancienneté et jours fériés marocains' },
                        { icon: FileSpreadsheet, title: 'CNSS', text: 'Fichier e-BDS et dossiers maladie à déposer' },
                        { icon: ShieldCheck, title: 'Loi 09-08', text: 'Registre des accès et durées de conservation' },
                        { icon: Languages, title: 'Trois langues', text: 'Français, arabe et anglais, au choix de chacun' },
                    ].map(({ icon: Icon, title, text }) => (
                        <li key={title} className="flex items-start gap-3">
                            <Icon className="mt-0.5 size-5 shrink-0" style={{ color: ACCENT }} aria-hidden />
                            <span>
                                <span className="block font-semibold">{t(title)}</span>
                                <span className="text-muted-foreground block text-sm">{t(text)}</span>
                            </span>
                        </li>
                    ))}
                </ul>
            </section>

            <Feature
                id="modules"
                eyebrow={t('Congés')}
                title={t('Une demande, un avis du manager, une décision des RH')}
                text={t(
                    'Fini les formulaires papier et les soldes tenus dans Excel. Chaque étape est notifiée et gardée dans l’historique de la demande.',
                )}
                points={[
                    t('Soldes calculés pour chacun : 1,5 jour par mois, ancienneté, jours fériés exclus.'),
                    t('Calendrier des absences par département, pour voir qui manque avant de valider.'),
                    t('Congés exceptionnels, maladie, sans solde et récupérations, chacun avec ses règles.'),
                    t('Un manager absent délègue ses validations le temps de son congé.'),
                ]}
                picture={
                    <BrowserFrame shot={SHOTS.calendar} address={address('/calendrier')} alt={t('Calendrier des absences du mois, par employé')} />
                }
            />

            <Feature
                reverse
                eyebrow={t('Pointage')}
                title={t('Le pointage depuis le téléphone, les retards comptés pour vous')}
                text={t('L’employé pointe son arrivée et son départ en un geste. Les RH voient qui est là, qui est en retard et qui n’a pas pointé.')}
                points={[
                    t('Vos horaires et votre tolérance de retard, réglés une fois.'),
                    t('Heures supplémentaires à 25, 50 et 100 %, reprises dans la paie.'),
                    t('Oubli de pointage : l’employé demande une correction, les RH la valident.'),
                    t('Récapitulatif du mois exporté en Excel.'),
                ]}
                picture={
                    <div className="relative pb-8 sm:pe-10">
                        <BrowserFrame
                            shot={SHOTS.attendance}
                            address={address('/admin/attendance')}
                            alt={t('Pointage du jour et récapitulatif du mois par employé')}
                        />
                        <PhoneFrame
                            alt={t('Bouton « Pointer le départ » sur le téléphone de l’employé')}
                            className="absolute end-0 bottom-0 !w-32 sm:!w-36"
                        />
                    </div>
                }
            />

            <Feature
                eyebrow={t('Planning des équipes')}
                title={t('Qui travaille quand, en 2×8, en 3×8 ou de nuit')}
                text={t(
                    'Donnez un cycle à une équipe et son planning se remplit. Cliquez sur un jour pour changer les heures d’une personne : elle est prévenue.',
                )}
                points={[
                    t('Pointage, heures supplémentaires, congés et paie suivent les heures de chacun.'),
                    t('Horaires du Ramadan donnés du premier au dernier jour, puis retour aux heures habituelles.'),
                    t('Limites du Code du travail rappelées : 44 h par semaine, 10 h par jour, un repos de 24 h.'),
                    t('Planning de la semaine en PDF, à afficher sur le lieu de travail.'),
                ]}
                picture={
                    <BrowserFrame
                        shot={SHOTS.planning}
                        address={address('/planning')}
                        alt={t('Planning de la semaine par équipe : matin, après-midi, repos et absences')}
                    />
                }
            />

            <Feature
                reverse
                eyebrow={t('Paie et indicateurs')}
                title={t('La paie du mois préparée à partir des pointages et des contrats')}
                text={t('Le service paie prépare les bulletins, les RH les valident, puis chaque employé retrouve le sien dans son espace.')}
                points={[
                    t('Prime d’ancienneté, heures supplémentaires et jours sans solde repris automatiquement.'),
                    t('Journal de paie et fichier e-BDS prêts pour la CNSS.'),
                    t('Effectif, rotation, absentéisme et masse salariale, par département.'),
                    t('Bilan social exporté en Excel ou en PDF.'),
                ]}
                picture={
                    <BrowserFrame
                        shot={SHOTS.indicators}
                        address={address('/admin/indicators')}
                        alt={t('Indicateurs RH : effectif, rotation, absentéisme et masse salariale')}
                    />
                }
            />

            <Feature
                eyebrow={t('Recrutement et évaluations')}
                title={t('Du candidat à l’employé, sans ressaisir le dossier')}
                text={t(
                    'Vos offres paraissent sur une page carrières à votre nom. À l’embauche, le dossier, le contrat et l’invitation sont créés d’un coup.',
                )}
                points={[
                    t('Candidats suivis en six étapes, avec l’avis du responsable de l’offre.'),
                    t('Entretiens planifiés et notés au même endroit.'),
                    t('Campagne annuelle : auto-évaluation, avis du manager, objectifs.'),
                    t('Augmentation ou promotion décidée par les RH et gardée dans le dossier.'),
                ]}
                picture={
                    <BrowserFrame
                        shot={SHOTS.recruitment}
                        address={address('/recrutement')}
                        alt={t('Offres d’emploi publiées et nombre de candidats en cours')}
                    />
                }
            />

            {/* The other modules (9.11): a piece of each one's own screen, then the smaller features by name. */}
            <section id="autres-modules" className="scroll-mt-16 border-t">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Les autres modules, sans supplément')}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t('Ils suivent chaque employé, du premier jour au solde de tout compte.')}
                    </p>
                    <ModuleTiles />
                    <h3 className="mt-12 text-lg font-semibold">{t('Également inclus')}</h3>
                    <ul className="mt-5 grid gap-x-8 gap-y-3.5 sm:grid-cols-2 lg:grid-cols-3">
                        {ALSO_INCLUDED.map(({ name }) => (
                            <CheckedItem key={name}>{t(name)}</CheckedItem>
                        ))}
                    </ul>
                </div>
            </section>

            {/* Pour votre secteur (9.7): one real need per sector, with the screen that meets it. */}
            <section id="secteurs" className="bg-muted/40 scroll-mt-16 border-y">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Pour votre secteur')}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t('Chaque métier a sa contrainte. Voici comment l’application y répond, sur ses vrais écrans.')}
                    </p>
                    <SectorTabs address={address} />
                </div>
            </section>

            {/* Named tools (9.2): each name is a working feature, nothing more. */}
            <section id="outils" className="scroll-mt-16 border-t">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Avec les outils que vous utilisez déjà')}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t('Vos fichiers entrent et sortent dans les formats que la CNSS, votre comptable et vos employés attendent.')}
                    </p>
                    <ul className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {TOOLS.map(({ icon: Icon, name, text }) => (
                            <li key={name} className="bg-card rounded-xl border p-5">
                                <Icon className="mb-4 size-6" style={{ color: ACCENT }} aria-hidden />
                                <h3 className="font-semibold">{t(name)}</h3>
                                <p className="text-muted-foreground mt-1.5 text-sm">{t(text)}</p>
                            </li>
                        ))}
                    </ul>
                    <p className="text-muted-foreground mt-6 max-w-2xl text-sm">
                        {t(
                            'Votre logiciel de paie, votre pointeuse ou votre tableau de bord peut aussi lire vos employés, congés et absences, avec une clé que vous créez.',
                        )}{' '}
                        <Link href={route('api.docs')} className="text-foreground underline underline-offset-4">
                            {t('Documentation de l’API')}
                        </Link>
                    </p>
                </div>
            </section>

            {/* Excel or the app (9.3): short and honest, including where Excel wins. */}
            <section id="comparaison" className="scroll-mt-16 border-t">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Excel ou :app', { app: t(name) })}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t(
                            'Excel reste très bien pour les chiffres. Pour suivre les congés, les validations et la paie de toute une équipe, voici la différence.',
                        )}
                    </p>
                    <div className="bg-card mt-12 hidden overflow-hidden rounded-xl border md:block">
                        <table className="w-full">
                            <caption className="sr-only">{t('Excel ou :app', { app: t(name) })}</caption>
                            <thead>
                                <tr className="bg-muted/40">
                                    <th scope="col" className="w-1/5 p-4 text-start">
                                        <span className="sr-only">{t('Sujet')}</span>
                                    </th>
                                    <th scope="col" className="text-muted-foreground p-4 text-start font-semibold">
                                        {t('Un fichier Excel')}
                                    </th>
                                    <th scope="col" className="p-4 text-start font-semibold" style={{ color: ACCENT }}>
                                        {t(name)}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {COMPARISON.map(({ topic, excel, app }) => (
                                    <tr key={topic} className="border-t">
                                        <th scope="row" className="p-4 text-start align-top font-semibold">
                                            {t(topic)}
                                        </th>
                                        <td className="text-muted-foreground p-4 align-top">{t(excel)}</td>
                                        <td className="p-4 align-top">{t(app, { monthly: prices.monthly })}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {/* Phones: one card per topic, so the app's column is never cut off. */}
                    <ul className="mt-10 grid gap-3 md:hidden">
                        {COMPARISON.map(({ topic, excel, app }) => (
                            <li key={topic} className="bg-card rounded-xl border p-4">
                                <h3 className="font-semibold">{t(topic)}</h3>
                                <p className="text-muted-foreground mt-3 text-sm">
                                    <span className="block text-xs font-medium tracking-wide uppercase">{t('Un fichier Excel')}</span>
                                    {t(excel)}
                                </p>
                                <p className="mt-3 text-sm">
                                    <span className="block text-xs font-medium tracking-wide uppercase" style={{ color: ACCENT }}>
                                        {t(name)}
                                    </span>
                                    {t(app, { monthly: prices.monthly })}
                                </p>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            <section className="bg-muted/40 border-y">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Chacun voit ce qui le concerne')}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t('Cinq rôles, cumulables. Le dossier de chaque employé réunit ses congés, pointages, contrats, pièces et bulletins.')}
                    </p>
                    <ul className="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        {ROLES.map(({ icon: Icon, title, text }) => (
                            <li key={title} className="bg-card rounded-xl border p-5">
                                <span
                                    className="mb-4 grid size-10 place-items-center rounded-lg"
                                    style={{ backgroundColor: `${ACCENT}14`, color: ACCENT }}
                                    aria-hidden
                                >
                                    <Icon className="size-5" />
                                </span>
                                <h3 className="font-semibold">{t(title)}</h3>
                                <p className="text-muted-foreground mt-1.5 text-sm">{t(text)}</p>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            {/* Côté employé (9.4): the page speaks to the employees too, with their own screens. */}
            <section id="employes" className="scroll-mt-16 overflow-hidden">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <p className="text-sm font-semibold" style={{ color: ACCENT }}>
                        {t('Côté employé')}
                    </p>
                    <h2 className={`${sectionHead} mt-3`}>{t('Vos employés n’ont besoin que de leur téléphone')}</h2>
                    <p className="text-muted-foreground mt-4 max-w-2xl text-lg">
                        {t('Rien à télécharger : leur espace s’ouvre dans le navigateur et s’installe sur l’écran d’accueil comme une application.')}
                    </p>
                    <ul className="mt-14 grid gap-12 sm:grid-cols-3 sm:gap-8">
                        {EMPLOYEE_SCREENS.map(({ shot, title, text, alt }) => (
                            <li key={title} className="flex flex-col items-center text-center">
                                <PhoneFrame shot={SHOTS[shot]} alt={t(alt)} className="!w-52 sm:!w-full sm:max-w-56" />
                                <h3 className="mt-8 text-lg font-semibold">{t(title)}</h3>
                                <p className="text-muted-foreground mt-1.5 max-w-72 text-sm">{t(text)}</p>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            <section className="mx-auto grid max-w-6xl items-center gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-2">
                <div>
                    <h2 className={sectionHead}>{t('Un espace à votre nom, en trois langues')}</h2>
                    <ul className="mt-8 grid gap-6">
                        {[
                            {
                                icon: Globe,
                                text: single
                                    ? t('Une seule page de connexion : votre e-mail ouvre l’espace de votre entreprise.')
                                    : t('Votre propre adresse : votre-entreprise.:domain', { domain }),
                            },
                            { icon: Palette, text: t('Votre logo et votre couleur sur chaque page, attestation et bulletin.') },
                            { icon: Languages, text: t('Français, arabe ou anglais : chaque employé choisit sa langue.') },
                            { icon: Smartphone, text: t('S’installe sur le téléphone comme une application.') },
                        ].map(({ icon: Icon, text }) => (
                            <li key={text} className="flex items-start gap-4">
                                <Icon className="mt-0.5 size-5 shrink-0" style={{ color: ACCENT }} aria-hidden />
                                <span>{text}</span>
                            </li>
                        ))}
                    </ul>
                </div>
                {single ? <CareersPreview domain={domain} /> : <SpacePreview domain={domain} />}
            </section>

            <section className="border-t">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Prêt en trois étapes')}</h2>
                    <ol className="mt-12 grid gap-8 md:grid-cols-3">
                        {[
                            {
                                title: 'Créez votre espace',
                                text: single
                                    ? 'Indiquez le nom de votre entreprise et choisissez votre mot de passe administrateur.'
                                    : 'Choisissez l’adresse de votre entreprise et votre mot de passe administrateur.',
                            },
                            {
                                title: 'Importez vos employés',
                                text: 'Un fichier Excel suffit : noms, matricules, départements, dates d’embauche et, en cours d’année, les soldes de congé du moment.',
                            },
                            {
                                title: 'Invitez votre équipe',
                                text: 'Chacun reçoit son lien par e-mail et peut demander son premier congé le jour même.',
                            },
                        ].map((step, i) => (
                            <li key={step.title} className="border-t-2 pt-6" style={{ borderColor: i === 0 ? ACCENT : undefined }}>
                                <span className="text-muted-foreground font-mono text-sm">0{i + 1}</span>
                                <h3 className="mt-2 text-xl font-semibold">{t(step.title)}</h3>
                                <p className="text-muted-foreground mt-2">{t(step.text)}</p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <section id="tarifs" className="bg-muted/40 scroll-mt-16 border-y">
                <div className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
                    <h2 className={sectionHead}>{t('Un prix par employé, rien d’autre')}</h2>
                    <p className="text-muted-foreground mt-4 mb-12 max-w-2xl text-lg">
                        {t('Vous payez pour les employés actifs du mois. Au mois, ou pour l’année à prix réduit.')}
                    </p>
                    <Pricing prices={prices} />
                </div>
            </section>

            {/* Security and data (9.1): the short version; the details on /securite. */}
            <section id="securite" className="scroll-mt-16">
                <div className="mx-auto grid max-w-6xl gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-[0.8fr_1.2fr]">
                    <div>
                        <h2 className={sectionHead}>{t('Sécurité et données')}</h2>
                        <p className="text-muted-foreground mt-4 text-lg">
                            {t('Les données de vos employés restent dans votre espace, et vous savez qui les consulte.')}
                        </p>
                        <Link href={route('security')} className={`${secondaryButton} mt-8`}>
                            {t('Tout sur la sécurité')}
                        </Link>
                    </div>
                    <ul className="grid gap-6 sm:grid-cols-2">
                        {[
                            { icon: ShieldCheck, title: 'Loi 09-08', text: 'Notice de confidentialité et durées de conservation appliquées.' },
                            { icon: ScrollText, title: 'Registre des accès', text: 'Chaque consultation de données personnelles est notée.' },
                            {
                                icon: Headset,
                                title: 'Support sur autorisation',
                                text: 'Notre support n’entre que si l’administrateur l’autorise, en lecture seule et pour un temps limité.',
                            },
                            {
                                icon: Download,
                                title: 'Export et suppression',
                                text: 'Toutes vos données en un fichier ZIP ; supprimées 30 jours après la fermeture de l’espace.',
                            },
                        ].map(({ icon: Icon, title, text }) => (
                            <li key={title} className="flex items-start gap-3">
                                <Icon className="mt-0.5 size-5 shrink-0" style={{ color: ACCENT }} aria-hidden />
                                <span>
                                    <span className="block font-semibold">{t(title)}</span>
                                    <span className="text-muted-foreground block text-sm">{t(text)}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            <section id="questions" className="scroll-mt-16 border-t">
                <div className="mx-auto grid max-w-6xl gap-12 px-5 py-20 md:px-8 md:py-28 lg:grid-cols-[0.8fr_1.2fr]">
                    <h2 className={sectionHead}>{t('Questions fréquentes')}</h2>
                    <div className="divide-y border-y">
                        {FAQ.map(({ q, a }) => (
                            <details key={q} className="group">
                                <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-4 py-5 font-medium [&::-webkit-details-marker]:hidden">
                                    {t(q)}
                                    <ChevronDown
                                        className="text-muted-foreground size-5 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                                        aria-hidden
                                    />
                                </summary>
                                <p className="text-muted-foreground pb-5">{t(a)}</p>
                            </details>
                        ))}
                    </div>
                </div>
            </section>

            <section className="px-5 pb-20 md:px-8 md:pb-28">
                <div className="mx-auto flex max-w-6xl flex-col items-start gap-6 rounded-2xl bg-neutral-950 px-6 py-14 text-white md:items-center md:px-12 md:py-20 md:text-center">
                    <h2 className="max-w-2xl text-3xl font-semibold tracking-tight text-balance md:text-4xl">
                        {t('Importez vos employés, les premières demandes suivent')}
                    </h2>
                    <p className="max-w-2xl text-lg text-white/70">
                        {single
                            ? t('Créez votre espace, importez la liste de vos employés depuis Excel et envoyez-leur leur invitation.')
                            : t('Choisissez votre adresse, importez la liste de vos employés depuis Excel et envoyez-leur leur invitation.')}
                    </p>
                    <div className="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
                        <Link href={route('signup')} className={primaryButton}>
                            {t('Créer mon espace')}
                        </Link>
                        <Link href={route('login')} className={`${secondaryButton} border-white/20 bg-transparent text-white hover:border-white/50`}>
                            {t('J’ai déjà un espace')}
                        </Link>
                    </div>
                </div>
            </section>
        </SiteLayout>
    );
}
