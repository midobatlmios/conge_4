import AppLogoIcon from '@/components/app-logo-icon';
import AppToaster from '@/components/app-toaster';
import ConfirmDialogHost from '@/components/confirm-dialog';
import DemoBanner from '@/components/demo-banner';
import LanguageSwitcher from '@/components/language-switcher';
import Notifications from '@/components/Notifications';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useAppName, useBrand } from '@/lib/brand';
import { applyLocale, intlLocale, t, useLocale } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { useOnPremise } from '@/lib/single-address';
import { type BreadcrumbItem } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    CalendarClock,
    CalendarDays,
    CalendarRange,
    CalendarSync,
    CalendarX,
    ChartColumn,
    ChevronDown,
    ChevronRight,
    CircleHelp,
    ClipboardList,
    Clock,
    ClockAlert,
    CreditCard,
    FileBadge,
    FileSpreadsheet,
    FileText,
    Filter,
    FolderSearch,
    Gauge,
    GraduationCap,
    Grid3x3,
    HandCoins,
    HeartHandshake,
    HeartPulse,
    KeyRound,
    Landmark,
    Laptop,
    LayoutDashboard,
    Menu,
    MessagesSquare,
    Network,
    Percent,
    Plug,
    Receipt,
    Scale,
    Settings,
    ShieldCheck,
    Sparkles,
    UsersRound,
    Wallet,
    X,
} from 'lucide-react';
import { CSSProperties, PropsWithChildren, useState } from 'react';

interface AppLayoutProps extends PropsWithChildren {
    breadcrumbs?: BreadcrumbItem[];
}

/** A sidebar link: highlighted, and announced as the current page, on its page and the pages under it. */
function NavLink({ href, onNavigate, children }: PropsWithChildren<{ href: string; onNavigate: () => void }>) {
    const path = usePage().url.split('?')[0];
    const current = path === href || path.startsWith(`${href}/`);

    return (
        <Link
            href={href}
            aria-current={current ? 'page' : undefined}
            className={`hover:bg-accent hover:text-accent-foreground focus-visible:ring-ring flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:outline-none ${
                current ? 'bg-accent text-accent-foreground' : ''
            }`}
            onClick={onNavigate}
        >
            {children}
        </Link>
    );
}

/** A platform admin's support visit (8.32): read-only, until a time; leaving goes back to the platform. */
function SupportBanner() {
    const support = usePage<{ support: { name: string; expires_at: string } | null }>().props.support;

    if (!support) return null;

    const until = new Date(support.expires_at).toLocaleTimeString(intlLocale(), { hour: '2-digit', minute: '2-digit' });

    return (
        <div
            role="status"
            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-amber-100 py-2 ps-16 pe-4 text-sm text-amber-950 lg:ps-4 dark:bg-amber-950 dark:text-amber-100 print:hidden"
        >
            <span>{t('Consultation par le support (:name), en lecture seule, jusqu’à :time.', { name: support.name, time: until })}</span>
            <button type="button" className="font-semibold underline underline-offset-2" onClick={() => router.post(route('support.exit'))}>
                {t('Quitter')}
            </button>
        </div>
    );
}

/** The account is being closed (8.36): its data is deleted on a date, unless the Administrateur cancels. */
function ClosingBanner() {
    const page = usePage<{ closing: { deletion_on: string } | null; auth: { user: { role: string } | null } }>();
    const closing = page.props.closing;

    if (!closing) return null;

    const on = new Date(`${closing.deletion_on}T00:00:00`).toLocaleDateString(intlLocale(), { day: 'numeric', month: 'long', year: 'numeric' });

    return (
        <div
            role="alert"
            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-red-100 py-2 ps-16 pe-4 text-sm text-red-950 lg:ps-4 dark:bg-red-950 dark:text-red-100 print:hidden"
        >
            <span>{t('Ce compte est en cours de fermeture : toutes ses données seront supprimées le :date.', { date: on })}</span>
            {page.props.auth.user?.role === 'admin' && (
                <Link href={route('admin.subscription.show')} className="font-semibold underline underline-offset-2">
                    {t('Télécharger les données ou annuler')}
                </Link>
            )}
        </div>
    );
}

/** An invoice unpaid too long (8.35): the space is read-only until the platform records the payment. */
function UnpaidBanner() {
    const page = usePage<{ unpaid: { number: string; amount: number; due_on: string } | null; auth: { user: { role: string } | null } }>();
    const unpaid = page.props.unpaid;

    if (!unpaid) return null;

    const due = new Date(`${unpaid.due_on}T00:00:00`).toLocaleDateString(intlLocale(), { day: 'numeric', month: 'long', year: 'numeric' });
    const isAdmin = page.props.auth.user?.role === 'admin';

    return (
        <div
            role="alert"
            className="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-red-100 py-2 ps-16 pe-4 text-sm text-red-950 lg:ps-4 dark:bg-red-950 dark:text-red-100 print:hidden"
        >
            <span>
                {t(
                    'Espace en lecture seule : la facture :number, échue le :date, n’est pas réglée. Vous pouvez consulter et exporter, mais pas créer ni modifier.',
                    {
                        number: unpaid.number,
                        date: due,
                    },
                )}{' '}
                {!isAdmin && t('Contactez votre administrateur.')}
            </span>
            {isAdmin && (
                <Link href={route('admin.subscription.show')} className="font-semibold underline underline-offset-2">
                    {t('Voir mes factures')}
                </Link>
            )}
        </div>
    );
}

export default function AppLayout({ children, breadcrumbs }: AppLayoutProps) {
    // @ts-expect-error: InertiaJS props typing is not strict, so we access user from props.auth.user
    const user = usePage().props.auth?.user || { name: 'Utilisateur' };
    // The company has teams or changed days (7.10): everyone gets « Planning ».
    const plansShifts = usePage<{ plansShifts?: boolean }>().props.plansShifts;
    const initials = user.name
        ? user.name
              .split(' ')
              .map((n: string) => n[0])
              .join('')
              .toUpperCase()
        : 'U';
    const can = usePermissions();
    const onPremise = useOnPremise();
    // Language of this page for t() and the page direction (Arabic: right to left).
    applyLocale(useLocale());
    const brand = useBrand();
    const appName = useAppName();
    const [logoutDialogOpen, setLogoutDialogOpen] = useState(false);
    const [sidebarOpen, setSidebarOpen] = useState(false);

    const handleLogout = () => {
        setLogoutDialogOpen(false);
        router.post('/logout');
    };

    return (
        <div className="bg-background flex min-h-screen">
            {/* First thing keyboard users reach: jump over the menu. */}
            <a
                href="#contenu"
                className="bg-background focus-visible:ring-ring sr-only z-[60] rounded-md border px-3 py-2 text-sm font-medium focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus-visible:ring-2 focus-visible:outline-none"
            >
                {t('Aller au contenu')}
            </a>

            {/* Mobile menu button */}
            <button
                type="button"
                aria-label={sidebarOpen ? t('Fermer le menu') : t('Ouvrir le menu')}
                aria-expanded={sidebarOpen}
                className="bg-background fixed start-4 top-4 z-50 rounded-md border p-2 lg:hidden print:hidden"
                onClick={() => setSidebarOpen(!sidebarOpen)}
            >
                {sidebarOpen ? <X className="h-6 w-6" /> : <Menu className="h-6 w-6" />}
            </button>

            {/* Sidebar */}
            <aside
                className={`fixed inset-y-0 start-0 z-40 w-64 transform transition-transform duration-200 ease-in-out lg:static lg:inset-auto lg:translate-x-0 print:hidden ${
                    sidebarOpen ? 'translate-x-0' : '-translate-x-full rtl:translate-x-full lg:rtl:translate-x-0'
                } bg-background flex h-screen flex-col justify-between border-e`}
            >
                <div>
                    {/* Logo/title */}
                    <div className="flex h-20 items-center gap-3 border-b bg-white px-6 shadow-sm dark:bg-[#181818]">
                        <AppLogoIcon className="h-11 w-11 text-base" />
                        {brand.name ? (
                            <span className="flex min-w-0 flex-col leading-tight">
                                <span
                                    className="truncate text-base font-extrabold text-(--brand) dark:text-white"
                                    style={{ '--brand': brand.color } as CSSProperties}
                                    title={brand.name}
                                >
                                    {brand.name}
                                </span>
                                <span className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{t('Espace RH')}</span>
                            </span>
                        ) : (
                            <span
                                className="text-lg leading-tight font-extrabold text-(--brand) dark:text-white"
                                style={{ '--brand': brand.color } as CSSProperties}
                            >
                                {appName}
                            </span>
                        )}
                    </div>
                    {/* Main navigation */}
                    <nav className="mt-4 px-4" aria-label={t('Menu principal')}>
                        <div className="text-muted-foreground mb-2 ps-2 text-xs">{t('Menu')}</div>
                        <ul className="space-y-1">
                            <li>
                                <NavLink href="/dashboard" onNavigate={() => setSidebarOpen(false)}>
                                    <LayoutDashboard className="h-4 w-4" /> {t('Espace employé')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/calendrier" onNavigate={() => setSidebarOpen(false)}>
                                    <CalendarRange className="h-4 w-4" /> {t('Calendrier')}
                                </NavLink>
                            </li>
                            {plansShifts && (
                                <li>
                                    <NavLink href="/planning" onNavigate={() => setSidebarOpen(false)}>
                                        <CalendarClock className="h-4 w-4" /> {t('Planning')}
                                    </NavLink>
                                </li>
                            )}
                            <li>
                                <NavLink href="/organigramme" onNavigate={() => setSidebarOpen(false)}>
                                    <Network className="h-4 w-4" /> {t('Organigramme')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/pointage" onNavigate={() => setSidebarOpen(false)}>
                                    <Clock className="h-4 w-4" /> {t('Mes pointages')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/evaluations" onNavigate={() => setSidebarOpen(false)}>
                                    <MessagesSquare className="h-4 w-4" /> {t('Entretiens annuels')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/formations" onNavigate={() => setSidebarOpen(false)}>
                                    <GraduationCap className="h-4 w-4" /> {t('Formations')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/notes-de-frais" onNavigate={() => setSidebarOpen(false)}>
                                    <Receipt className="h-4 w-4" /> {t('Notes de frais')}
                                </NavLink>
                            </li>
                            <li>
                                <NavLink href="/aide" onNavigate={() => setSidebarOpen(false)}>
                                    <CircleHelp className="h-4 w-4" /> {t('Aide')}
                                </NavLink>
                            </li>
                            {can.recruitment && (
                                <li>
                                    <NavLink href="/recrutement" onNavigate={() => setSidebarOpen(false)}>
                                        <Briefcase className="h-4 w-4" /> {t('Recrutement')}
                                    </NavLink>
                                </li>
                            )}
                            {user.is_manager && (
                                <li>
                                    <NavLink href="/equipe" onNavigate={() => setSidebarOpen(false)}>
                                        <UsersRound className="h-4 w-4" /> {t('Mon équipe')}
                                    </NavLink>
                                </li>
                            )}
                            {(user.is_manager || can.manage_hr) && (
                                <li>
                                    <NavLink href="/pointage/corrections" onNavigate={() => setSidebarOpen(false)}>
                                        <ClockAlert className="h-4 w-4" /> {t('Corrections de pointage')}
                                    </NavLink>
                                </li>
                            )}
                            {can.view_hr && (
                                <>
                                    <li>
                                        <NavLink href="/admin/overview" onNavigate={() => setSidebarOpen(false)}>
                                            <Gauge className="h-4 w-4" /> {t("Vue d'ensemble")}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/demandes" onNavigate={() => setSidebarOpen(false)}>
                                            <FileText className="h-4 w-4" /> {t('Gérer les demandes')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/users" onNavigate={() => setSidebarOpen(false)}>
                                            <Settings className="h-4 w-4" /> {t('Gérer les employés')}
                                        </NavLink>
                                    </li>
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/departments" onNavigate={() => setSidebarOpen(false)}>
                                                <Building2 className="h-4 w-4" /> {t('Départements')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/sites" onNavigate={() => setSidebarOpen(false)}>
                                                <Building2 className="h-4 w-4" /> {t('Sites')}
                                            </NavLink>
                                        </li>
                                    )}
                                    <li>
                                        <NavLink href="/admin/arrivees-departs" onNavigate={() => setSidebarOpen(false)}>
                                            <ClipboardList className="h-4 w-4" /> {t('Arrivées et départs')}
                                        </NavLink>
                                    </li>
                                    {can.manage_hr && (
                                        <>
                                            <li>
                                                <NavLink href="/admin/materiel" onNavigate={() => setSidebarOpen(false)}>
                                                    <Laptop className="h-4 w-4" /> {t('Matériel')}
                                                </NavLink>
                                            </li>
                                            <li>
                                                <NavLink href="/admin/sante-travail" onNavigate={() => setSidebarOpen(false)}>
                                                    <HeartPulse className="h-4 w-4" /> {t('Santé au travail')}
                                                </NavLink>
                                            </li>
                                            <li>
                                                <NavLink href="/admin/disciplinaire" onNavigate={() => setSidebarOpen(false)}>
                                                    <Scale className="h-4 w-4" /> {t('Dossiers disciplinaires')}
                                                </NavLink>
                                            </li>
                                        </>
                                    )}
                                    <li>
                                        <NavLink href="/admin/documents" onNavigate={() => setSidebarOpen(false)}>
                                            <FolderSearch className="h-4 w-4" /> {t('Documents')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/attestations" onNavigate={() => setSidebarOpen(false)}>
                                            <FileBadge className="h-4 w-4" /> {t('Attestations')}
                                        </NavLink>
                                    </li>
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/company" onNavigate={() => setSidebarOpen(false)}>
                                                <Landmark className="h-4 w-4" /> {t('Entreprise')}
                                            </NavLink>
                                        </li>
                                    )}
                                    <li>
                                        <NavLink href="/admin/indicators" onNavigate={() => setSidebarOpen(false)}>
                                            <ChartColumn className="h-4 w-4" /> {t('Indicateurs RH')}
                                        </NavLink>
                                    </li>
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/absences-repetees" onNavigate={() => setSidebarOpen(false)}>
                                                <CalendarX className="h-4 w-4" /> {t('Absences répétées')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/couverture" onNavigate={() => setSidebarOpen(false)}>
                                                <Grid3x3 className="h-4 w-4" /> {t('Couverture des équipes')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/recrutement-remuneration" onNavigate={() => setSidebarOpen(false)}>
                                                <Filter className="h-4 w-4" /> {t('Recrutement et rémunération')}
                                            </NavLink>
                                        </li>
                                    )}
                                    <li>
                                        <NavLink href="/admin/reviews" onNavigate={() => setSidebarOpen(false)}>
                                            <MessagesSquare className="h-4 w-4" /> {t('Campagnes d’entretiens')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/formations" onNavigate={() => setSidebarOpen(false)}>
                                            <GraduationCap className="h-4 w-4" /> {t('Plan de formation')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/competences" onNavigate={() => setSidebarOpen(false)}>
                                            <Sparkles className="h-4 w-4" /> {t('Compétences')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/attendance" onNavigate={() => setSidebarOpen(false)}>
                                            <Clock className="h-4 w-4" /> {t('Pointage')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/horaires" onNavigate={() => setSidebarOpen(false)}>
                                            <CalendarSync className="h-4 w-4" /> {t('Horaires et équipes')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/payslips" onNavigate={() => setSidebarOpen(false)}>
                                            <Wallet className="h-4 w-4" /> {t('Bulletins de paie')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/retraite-mutuelle" onNavigate={() => setSidebarOpen(false)}>
                                            <HeartHandshake className="h-4 w-4" /> {t('Retraite et mutuelle')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/prets" onNavigate={() => setSidebarOpen(false)}>
                                            <HandCoins className="h-4 w-4" /> {t('Prêts et avances')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/declaration-ir" onNavigate={() => setSidebarOpen(false)}>
                                            <Landmark className="h-4 w-4" /> {t('Déclaration annuelle IR')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/notes-de-frais" onNavigate={() => setSidebarOpen(false)}>
                                            <Receipt className="h-4 w-4" /> {t('Suivi des notes de frais')}
                                        </NavLink>
                                    </li>
                                    <li>
                                        <NavLink href="/admin/payroll" onNavigate={() => setSidebarOpen(false)}>
                                            <FileSpreadsheet className="h-4 w-4" /> {t('Export paie')}
                                        </NavLink>
                                    </li>
                                    {can.manage_roles && (
                                        <li>
                                            <NavLink href="/admin/payroll-rates" onNavigate={() => setSidebarOpen(false)}>
                                                <Percent className="h-4 w-4" /> {t('Taux de paie')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_hr && (
                                        <li>
                                            <NavLink href="/admin/holidays" onNavigate={() => setSidebarOpen(false)}>
                                                <CalendarDays className="h-4 w-4" /> {t('Jours fériés')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_roles && (
                                        <li>
                                            <NavLink href="/admin/privacy" onNavigate={() => setSidebarOpen(false)}>
                                                <ShieldCheck className="h-4 w-4" /> {t('Protection des données')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_roles && (
                                        <li>
                                            <NavLink href="/admin/securite" onNavigate={() => setSidebarOpen(false)}>
                                                <KeyRound className="h-4 w-4" /> {t('Sécurité des connexions')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_roles && (
                                        <li>
                                            <NavLink href="/admin/api" onNavigate={() => setSidebarOpen(false)}>
                                                <Plug className="h-4 w-4" /> {t('Connexions API')}
                                            </NavLink>
                                        </li>
                                    )}
                                    {can.manage_roles && !onPremise && (
                                        <li>
                                            <NavLink href="/admin/abonnement" onNavigate={() => setSidebarOpen(false)}>
                                                <CreditCard className="h-4 w-4" /> {t('Abonnement')}
                                            </NavLink>
                                        </li>
                                    )}
                                </>
                            )}
                        </ul>
                    </nav>
                </div>
                {/* Bottom section */}
                <div className="mb-4 px-4">
                    {/* User profile dropdown */}
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            {/* A real button: reachable with the keyboard and announced as a menu. */}
                            <button
                                type="button"
                                aria-label={t('Menu du compte de :name', { name: user.name || t('Utilisateur') })}
                                className="hover:bg-accent focus-visible:ring-ring flex w-full cursor-pointer items-center gap-3 rounded-lg p-2 text-start select-none focus-visible:ring-2 focus-visible:outline-none"
                            >
                                <span
                                    aria-hidden="true"
                                    className="bg-muted flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-lg font-bold"
                                >
                                    {initials}
                                </span>
                                <span className="truncate text-sm font-medium">{user.name || t('Utilisateur')}</span>
                                <ChevronDown aria-hidden="true" className="text-muted-foreground ms-auto h-4 w-4" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent className="mb-2 w-56" align="end">
                            <DropdownMenuItem asChild>
                                <Link href="/settings/profile" onClick={() => setSidebarOpen(false)}>
                                    {t('Mon profil')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/settings/personal-data" onClick={() => setSidebarOpen(false)}>
                                    {t('Données personnelles')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/settings/attestations" onClick={() => setSidebarOpen(false)}>
                                    {t('Mes attestations')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/protection-des-donnees" onClick={() => setSidebarOpen(false)}>
                                    {t('Protection des données')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/settings/password" onClick={() => setSidebarOpen(false)}>
                                    {t('Mot de passe')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild>
                                <Link href="/settings/appearance" onClick={() => setSidebarOpen(false)}>
                                    {t('Apparence')}
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem onClick={() => setLogoutDialogOpen(true)}>{t('Déconnexion')}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </aside>

            {/* Main content */}
            <main className="flex w-full min-w-0 flex-1 flex-col">
                <DemoBanner />
                <SupportBanner />
                <UnpaidBanner />
                <ClosingBanner />
                {/* Header */}
                <header className="flex h-16 items-center justify-between gap-4 border-b ps-16 pe-4 lg:ps-4 print:hidden">
                    {/* Phones: no breadcrumb (each page shows its title), so the bar never widens the page. */}
                    <div className="flex min-w-0 items-center gap-2">
                        {breadcrumbs && breadcrumbs.length > 0 && (
                            <nav className="hidden min-w-0 items-center space-x-1 overflow-x-auto text-sm sm:flex">
                                {breadcrumbs.map((item, index) => (
                                    <div key={item.href} className="flex items-center">
                                        {index > 0 && <ChevronRight className="text-muted-foreground mx-1 h-4 w-4" />}
                                        <Link
                                            href={item.href}
                                            className={`text-sm whitespace-nowrap ${
                                                index === breadcrumbs.length - 1
                                                    ? 'text-foreground font-medium'
                                                    : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {t(item.title)}
                                        </Link>
                                    </div>
                                ))}
                            </nav>
                        )}
                    </div>
                    <div className="flex shrink-0 items-center gap-4">
                        <LanguageSwitcher />
                        <Notifications />
                        <Link href="/logout" method="post" className="text-muted-foreground hover:text-foreground text-sm">
                            {t('Déconnexion')}
                        </Link>
                    </div>
                </header>
                {/* Page content */}
                <div id="contenu" tabIndex={-1} className="flex-1 overflow-auto p-4 focus:outline-none">
                    {children}
                </div>
            </main>

            {/* Logout confirmation dialog */}
            {/* App-wide toasts and the confirm/prompt dialog. */}
            <AppToaster />
            <ConfirmDialogHost />

            <Dialog open={logoutDialogOpen} onOpenChange={setLogoutDialogOpen}>
                <DialogContent>
                    <DialogHeader>{t('Êtes-vous sûr de vouloir vous déconnecter ?')}</DialogHeader>
                    <DialogFooter>
                        <Button variant="secondary" onClick={() => setLogoutDialogOpen(false)}>
                            {t('Annuler')}
                        </Button>
                        <Button variant="destructive" onClick={handleLogout}>
                            {t('Oui, déconnexion')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
