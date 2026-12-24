import SiteLayout, { ACCENT, primaryButton } from '@/layouts/site-layout';
import { Head, Link, usePage } from '@inertiajs/react';
import { type ReactNode } from 'react';

/**
 * Guides for search engines (9.10), in French: each one answers a question HR
 * people search for, with the figures the app itself applies (passed by
 * PublicSiteController::guide), then shows how the app does it.
 */

type Rate = { label: string; rate: number; capped: boolean };

interface Props {
    slug: 'calcul-conges-payes-maroc' | 'declaration-cnss-e-bds' | 'jours-feries-maroc';
    title: string;
    guides: { slug: string; title: string }[];
    leave: {
        perYear: number;
        perMonth: number;
        seniorityDays: number;
        seniorityYears: number;
        maxDays: number;
        eligibilityMonths: number;
        typeLimits: Record<string, number>;
        cnssMinDays: number;
        cnssFilingDays: number;
    };
    cnss: { employeeRate: number; ceiling: number; amoEmployeeRate: number; employer: Rate[] };
    holidays: { date: string; name: string }[];
}

const nf = (n: number, digits = 2) => n.toLocaleString('fr-FR', { maximumFractionDigits: digits });
const pct = (rate: number) => `${nf(rate * 100)} %`;
const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const dayMonth = (monthDay: string) => {
    const [month, day] = monthDay.split('-').map(Number);
    return `${day === 1 ? '1er' : day} ${MONTHS[month - 1]}`;
};

const DESCRIPTIONS: Record<Props['slug'], string> = {
    'calcul-conges-payes-maroc':
        'Comment calculer les congés payés au Maroc : 1,5 jour par mois, jours d’ancienneté, condition des 6 mois, jours fériés et congés exceptionnels, avec un exemple chiffré.',
    'declaration-cnss-e-bds':
        'La déclaration CNSS mensuelle au Maroc : le bordereau e-BDS, Damancom, le délai du 10 du mois, les taux de cotisation salarié et employeur.',
    'jours-feries-maroc':
        'La liste des jours fériés au Maroc : fêtes nationales à date fixe et fêtes religieuses selon le calendrier lunaire, et leur effet sur les congés.',
};

function H2({ children }: { children: ReactNode }) {
    return <h2 className="mt-12 text-2xl font-semibold tracking-tight">{children}</h2>;
}

function P({ children }: { children: ReactNode }) {
    return <p className="text-muted-foreground mt-4 leading-relaxed">{children}</p>;
}

function List({ items }: { items: ReactNode[] }) {
    return (
        <ul className="text-muted-foreground mt-4 grid list-disc gap-2 ps-5 leading-relaxed">
            {items.map((item, i) => (
                <li key={i}>{item}</li>
            ))}
        </ul>
    );
}

/** « Ce que fait {name} »: what the app does for this topic, and the call to action. */
function InTheApp({ points }: { points: string[] }) {
    const { name } = usePage<{ name: string }>().props;

    return (
        <aside className="mt-12 rounded-xl border p-6" style={{ borderColor: `${ACCENT}40`, backgroundColor: `${ACCENT}08` }}>
            <h2 className="text-lg font-semibold">Ce que fait {name}</h2>
            <List items={points} />
            <Link href={route('signup')} className={`${primaryButton} mt-6`}>
                Créer mon espace
            </Link>
        </aside>
    );
}

function LeaveGuide({ leave }: Pick<Props, 'leave'>) {
    // Example: hired 1 March 2020, balance read on 30 June 2026 (checked against LeaveCalculator in PublicSiteTest).
    const years = 5; // full years of service on 1 January 2026
    const entitlement = Math.min(leave.perYear + Math.floor(years / leave.seniorityYears) * leave.seniorityDays, leave.maxDays);
    const exact = (6 * entitlement) / 12;
    const earned = Math.floor(exact * 2) / 2;

    return (
        <>
            <P>
                Au Maroc, le Code du travail donne à chaque salarié un congé annuel payé qui s’acquiert mois après mois. Voici comment le calculer,
                avec les règles que l’application applique elle-même.
            </P>

            <H2>1,5 jour par mois de travail</H2>
            <P>
                Le salarié acquiert {nf(leave.perMonth)} jour de congé par mois de service, soit {leave.perYear} jours pour une année complète. Un
                salarié embauché en cours d’année acquiert ses jours à partir de sa date d’embauche.
            </P>

            <H2>Les jours d’ancienneté</H2>
            <P>
                Le droit augmente de {nf(leave.seniorityDays)} jour par période entière de {leave.seniorityYears} ans de service, sans pouvoir
                dépasser {leave.maxDays} jours par an.
            </P>

            <H2>La condition des {leave.eligibilityMonths} mois</H2>
            <P>
                Le droit au congé annuel est ouvert après {leave.eligibilityMonths} mois de service continu. Les jours acquis pendant cette période ne
                sont pas perdus : ils sont pris ensuite.
            </P>

            <H2>Ce qui ne se décompte pas</H2>
            <List
                items={[
                    'Les jours de repos hebdomadaire et les jours fériés tombant pendant le congé ne sont pas décomptés.',
                    `Les congés pour événements familiaux s’ajoutent au congé annuel : mariage du salarié (${leave.typeLimits.mariage} jours), naissance (${leave.typeLimits.naissance} jours), décès d’un proche (jusqu’à ${leave.typeLimits.deces} jours selon le lien de parenté).`,
                    `La maladie suspend le contrat et ne consomme pas de congé. À partir de ${leave.cnssMinDays} jours d’arrêt, la CNSS verse des indemnités journalières ; le dossier se dépose dans les ${leave.cnssFilingDays} jours.`,
                ]}
            />

            <H2>Exemple chiffré</H2>
            <P>
                Une salariée embauchée le 1er mars 2020 a {years} années complètes de service au 1er janvier 2026. Son droit pour 2026 est de{' '}
                {leave.perYear} + {nf(Math.floor(years / leave.seniorityYears) * leave.seniorityDays)} = {nf(entitlement)} jours. Au 30 juin, elle a
                travaillé 6 mois de l’année : 6 × {nf(entitlement)} ÷ 12 = {nf(exact)} jours, arrondis à {nf(earned)} jours (à la demi-journée
                inférieure). On retire les jours déjà pris, et on ajoute ceux reportés de l’année précédente.
            </P>

            <InTheApp
                points={[
                    'Le solde de chacun se calcule tout seul, chaque mois, ancienneté comprise.',
                    'Les jours de la demande sont comptés hors week-ends et jours fériés de votre site.',
                    'Les jours non pris passent à l’année suivante et sont à prendre avant le 31 mars.',
                    'Vous démarrez en cours d’année ? Les soldes du moment s’importent avec vos employés depuis Excel.',
                ]}
            />
        </>
    );
}

function CnssGuide({ cnss }: Pick<Props, 'cnss'>) {
    return (
        <>
            <P>
                Chaque mois, l’employeur déclare à la CNSS les salaires versés et paie les cotisations correspondantes. La déclaration se fait en
                ligne sur le portail Damancom.
            </P>

            <H2>Qu’est-ce que l’e-BDS ?</H2>
            <P>
                Le BDS (bordereau de déclaration des salaires) liste, pour le mois, chaque salarié avec son numéro d’immatriculation, ses jours
                travaillés et son salaire. L’e-BDS est sa version électronique : un fichier au format fixé par la CNSS, déposé sur Damancom au lieu
                d’une saisie salarié par salarié.
            </P>

            <H2>Le calendrier</H2>
            <List
                items={[
                    'Le mois M est déclaré et payé au plus tard le 10 du mois M + 1 (les salaires de janvier avant le 10 février).',
                    'Un retard de déclaration ou de paiement entraîne des majorations : mieux vaut déclarer dès la paie validée.',
                    'La CNSS prolonge parfois ce délai à titre exceptionnel : elle l’annonce sur son site et sur Damancom.',
                ]}
            />

            <H2>Les taux de cotisation</H2>
            <P>
                Les prestations sociales sont calculées sur le salaire brut plafonné à {nf(cnss.ceiling, 0)} DH par mois ; les autres cotisations, sur
                le salaire brut total.
            </P>
            <div className="mt-6 overflow-x-auto rounded-xl border">
                <table className="w-full text-sm">
                    <caption className="sr-only">Taux de cotisation CNSS</caption>
                    <thead className="bg-muted/40">
                        <tr>
                            <th scope="col" className="p-3 text-start">
                                Cotisation
                            </th>
                            <th scope="col" className="p-3 text-end">
                                Salarié
                            </th>
                            <th scope="col" className="p-3 text-end">
                                Employeur
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {cnss.employer.map((line, i) => (
                            <tr key={line.label} className="border-t">
                                <th scope="row" className="p-3 text-start font-normal">
                                    {line.label}
                                    {line.capped && <span className="text-muted-foreground"> (plafonné)</span>}
                                </th>
                                <td className="p-3 text-end tabular-nums">
                                    {i === 0 ? pct(cnss.employeeRate) : line.label.startsWith('AMO') ? pct(cnss.amoEmployeeRate) : '—'}
                                </td>
                                <td className="p-3 text-end tabular-nums">{pct(line.rate)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="text-muted-foreground mt-3 text-xs">
                Taux utilisés par l’application. Ils changent avec les décisions de la CNSS : faites-les confirmer par votre comptable.
            </p>

            <InTheApp
                points={[
                    'La paie du mois calcule les cotisations de chaque bulletin et le journal de paie.',
                    'Une fois la paie validée, le fichier e-BDS du mois se télécharge en un clic. Vérifiez-le sur Damancom avant votre première déclaration.',
                    'Les arrêts maladie à déclarer à la CNSS sont signalés aux RH, avec leur date limite.',
                ]}
            />
        </>
    );
}

function HolidaysGuide({ holidays }: Pick<Props, 'holidays'>) {
    return (
        <>
            <P>
                Les jours fériés sont chômés et payés. Au Maroc, ils sont de deux sortes : les fêtes nationales, toujours à la même date, et les fêtes
                religieuses, qui suivent le calendrier lunaire.
            </P>

            <H2>Les fêtes nationales</H2>
            <div className="mt-6 overflow-hidden rounded-xl border">
                <table className="w-full text-sm">
                    <caption className="sr-only">Fêtes nationales au Maroc</caption>
                    <tbody>
                        {holidays.map(({ date, name }) => (
                            <tr key={date} className="border-t first:border-t-0">
                                <th scope="row" className="w-40 p-3 text-start font-semibold tabular-nums">
                                    {dayMonth(date)}
                                </th>
                                <td className="p-3">{name}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <H2>Les fêtes religieuses</H2>
            <P>
                Aïd al-Fitr, Aïd al-Adha, le 1er Moharram (Nouvel An de l’Hégire) et Aïd al-Mawlid suivent le calendrier lunaire : leurs dates
                avancent d’environ 11 jours chaque année et sont confirmées par le ministère des Habous et des Affaires islamiques, souvent la veille
                au soir. Le nombre de jours chômés pour chacune est fixé par les textes officiels.
            </P>

            <H2>Jours fériés et congés</H2>
            <List
                items={[
                    'Un jour férié qui tombe pendant un congé annuel n’est pas décompté du solde.',
                    'Un salarié qui travaille un jour férié a droit à une majoration de ses heures.',
                ]}
            />

            <InTheApp
                points={[
                    'Les fêtes nationales ci-dessus sont déjà enregistrées dans votre espace.',
                    'Les RH ajoutent chaque année les dates des fêtes religieuses, en une minute.',
                    'Chaque site peut avoir ses propres jours fériés en plus.',
                    'Les demandes de congé et le pointage en tiennent compte automatiquement.',
                ]}
            />
        </>
    );
}

export default function Guide({ slug, title, guides, leave, cnss, holidays }: Props) {
    const description = DESCRIPTIONS[slug];
    const url = route('guides.show', slug);
    const article = { '@context': 'https://schema.org', '@type': 'Article', headline: title, description, inLanguage: 'fr', mainEntityOfPage: url };

    return (
        <SiteLayout>
            <Head title={title}>
                <meta name="description" content={description} />
                <link rel="canonical" href={url} />
                <meta property="og:title" content={title} />
                <meta property="og:description" content={description} />
                <script type="application/ld+json">{JSON.stringify(article)}</script>
            </Head>

            <article lang="fr" dir="ltr" className="mx-auto max-w-3xl px-5 py-16 md:px-8 md:py-24">
                <nav aria-label="Fil d’Ariane" className="text-muted-foreground text-sm">
                    <Link href={route('home')} className="hover:text-foreground underline-offset-4 hover:underline">
                        Accueil
                    </Link>{' '}
                    / Guides
                </nav>
                <h1 className="mt-4 text-4xl font-semibold tracking-tight text-balance md:text-5xl">{title}</h1>

                {slug === 'calcul-conges-payes-maroc' && <LeaveGuide leave={leave} />}
                {slug === 'declaration-cnss-e-bds' && <CnssGuide cnss={cnss} />}
                {slug === 'jours-feries-maroc' && <HolidaysGuide holidays={holidays} />}

                <p className="text-muted-foreground mt-12 border-t pt-6 text-xs leading-relaxed">
                    Ce guide résume les règles générales. Votre convention collective ou votre contrat peuvent prévoir mieux ; en cas de doute,
                    référez-vous aux textes officiels ou à votre conseil.
                </p>

                <nav aria-label="Autres guides" className="mt-10">
                    <h2 className="text-lg font-semibold">Autres guides</h2>
                    <ul className="mt-3 grid gap-2">
                        {guides
                            .filter((guide) => guide.slug !== slug)
                            .map((guide) => (
                                <li key={guide.slug}>
                                    <Link href={route('guides.show', guide.slug)} className="underline underline-offset-4" style={{ color: ACCENT }}>
                                        {guide.title}
                                    </Link>
                                </li>
                            ))}
                    </ul>
                </nav>
            </article>
        </SiteLayout>
    );
}
