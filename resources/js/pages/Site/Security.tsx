import SiteLayout, { ACCENT, primaryButton, secondaryButton } from '@/layouts/site-layout';
import { useT } from '@/lib/i18n';
import { useSingleAddress } from '@/lib/single-address';
import { Head, Link } from '@inertiajs/react';
import { Building2, Download, Headset, KeyRound, type LucideIcon, Plug, Server, ShieldCheck, Users } from 'lucide-react';

interface Props {
    /** Days between closing a space and deleting its data (config/billing.php). */
    closureDays: number;
    /** How long an Administrateur can let the support in (SupportAccessController::DAYS). */
    supportDays: number[];
    /** Longest support visit (SupportSession::MAX_MINUTES). */
    supportMinutes: number;
    /** Retention periods in years (config/conge.php), applied from « Protection des données ». */
    retention: { medical: number; personal: number; anonymize: number; candidates: number };
    /** Only what is really set up (config/site.php); null lines are not shown. */
    hosting: { provider: string | null; region: string | null; backupDays: number | null };
}

function Block({ icon: Icon, title, points }: { icon: LucideIcon; title: string; points: string[] }) {
    return (
        <section className="bg-card rounded-xl border p-6">
            <div className="flex items-center gap-3">
                <span
                    className="grid size-10 shrink-0 place-items-center rounded-lg"
                    style={{ backgroundColor: `${ACCENT}14`, color: ACCENT }}
                    aria-hidden
                >
                    <Icon className="size-5" />
                </span>
                <h2 className="text-lg font-semibold">{title}</h2>
            </div>
            <ul className="text-muted-foreground mt-5 grid list-disc gap-2.5 ps-5 leading-relaxed">
                {points.map((point) => (
                    <li key={point}>{point}</li>
                ))}
            </ul>
        </section>
    );
}

/**
 * « Sécurité et données » (9.1): what protects the companies' data, in plain
 * words. Only real facts: every figure comes from the rules the app applies.
 */
export default function Security({ closureDays, supportDays, supportMinutes, retention, hosting }: Props) {
    const single = useSingleAddress();
    const t = useT();

    const hostingPoints = [
        hosting.provider ? t('Hébergé chez :provider.', { provider: hosting.provider }) : null,
        hosting.region ? t('Données stockées dans la région : :region.', { region: hosting.region }) : null,
        hosting.backupDays ? t('Base de données sauvegardée, sauvegardes gardées :days jours.', { days: hosting.backupDays }) : null,
    ].filter((point): point is string => point !== null);

    return (
        <SiteLayout>
            <Head title={t('Sécurité et données')}>
                <meta
                    name="description"
                    content={t(
                        'Comment les données de vos employés sont séparées, protégées et rendues : loi 09-08, registre des accès, support, export.',
                    )}
                />
            </Head>

            <div className="mx-auto grid max-w-5xl gap-12 px-5 py-16 md:px-8 md:py-20">
                <header className="grid max-w-3xl gap-4">
                    <h1 className="text-4xl font-semibold tracking-tight text-balance md:text-5xl">{t('Sécurité et données')}</h1>
                    <p className="text-muted-foreground text-lg text-pretty">
                        {t(
                            'Salaires, CIN, numéros CNSS, certificats médicaux : les données de vos employés sont sensibles. Voici, sans formule vague, ce qui les protège.',
                        )}
                    </p>
                </header>

                <div className="grid gap-6 md:grid-cols-2">
                    <Block
                        icon={Building2}
                        title={t('Chaque entreprise chez elle')}
                        points={[
                            single
                                ? t('Un compte appartient à une seule entreprise et n’ouvre que l’espace de celle-ci.')
                                : t('Votre espace a sa propre adresse, et un compte ne se connecte que sur l’adresse de son entreprise.'),
                            t('Chaque donnée est rattachée à son entreprise ; une page ne lit que celles de l’espace ouvert.'),
                            t('Les fichiers (pièces du dossier, CV, logo) sont rangés à part pour chaque entreprise.'),
                        ]}
                    />
                    <Block
                        icon={Users}
                        title={t('Chacun voit ce qui le concerne')}
                        points={[
                            t('Un employé voit son propre dossier, un manager les demandes de son équipe, la paie les bulletins, les RH l’ensemble.'),
                            t('Seul l’administrateur donne les rôles et règle l’abonnement.'),
                        ]}
                    />
                    <Block
                        icon={KeyRound}
                        title={t('Une connexion protégée')}
                        points={[
                            t('Les mots de passe ne sont jamais enregistrés en clair.'),
                            t('Après plusieurs essais manqués, la connexion est bloquée un moment.'),
                            t('Double authentification : un code du téléphone en plus du mot de passe, que l’entreprise peut rendre obligatoire.'),
                            t('Les échanges avec l’application sont chiffrés (HTTPS).'),
                        ]}
                    />
                    <Block
                        icon={ShieldCheck}
                        title={t('Loi 09-08')}
                        points={[
                            t(
                                'Votre entreprise reste responsable du traitement ; la plateforme traite les données pour son compte, uniquement pour fournir le service.',
                            ),
                            t('Une notice de confidentialité, dans l’application, informe chaque employé de ses droits.'),
                            t('Un registre des accès note qui a consulté ou modifié les données personnelles d’un employé, et quand.'),
                            t(
                                'Durées de conservation : certificats médicaux :medical ans après le congé, données personnelles d’un ancien employé :personal ans après son départ, puis anonymisation après :anonymize ans ; candidatures non retenues :candidates ans.',
                                retention,
                            ),
                        ]}
                    />
                    <Block
                        icon={Headset}
                        title={t('Le support n’entre qu’avec votre accord')}
                        points={[
                            t('L’équipe de la plateforme ne voit que des chiffres d’usage : nombre d’employés, de demandes, de connexions.'),
                            t('Elle n’entre dans votre espace que si l’administrateur l’autorise, pour :days jours au plus.', {
                                days: Math.max(...supportDays),
                            }),
                            t('En lecture seule, :minutes minutes par visite au plus ; chaque visite est inscrite au registre des accès.', {
                                minutes: supportMinutes,
                            }),
                            t('L’autorisation se retire à tout moment, depuis la page Protection des données.'),
                        ]}
                    />
                    <Block
                        icon={Plug}
                        title={t('Un logiciel connecté ne fait que lire')}
                        points={[
                            t(
                                'Seul l’administrateur connecte un logiciel : une clé pour chacun, avec les données choisies et une date de fin. Il la retire quand il veut.',
                            ),
                            t('CIN, numéros CNSS, RIB, salaires, certificats et dossiers disciplinaires ne sont jamais accessibles par ce moyen.'),
                            t(
                                'Ses lectures sont notées au registre des accès, et la notice de confidentialité dit aux employés quel logiciel lit leurs données.',
                            ),
                        ]}
                    />
                    <Block
                        icon={Download}
                        title={t('Vos données restent les vôtres')}
                        points={[
                            t(
                                'L’administrateur télécharge à tout moment toutes les données de l’entreprise : un fichier ZIP avec un tableau par module et les fichiers.',
                            ),
                            t('Après la fermeture de l’espace, tout est supprimé :days jours plus tard ; d’ici là, la fermeture s’annule.', {
                                days: closureDays,
                            }),
                            t('Seules les factures de l’abonnement sont gardées.'),
                        ]}
                    />
                    {hostingPoints.length > 0 && <Block icon={Server} title={t('Hébergement et sauvegardes')} points={hostingPoints} />}
                </div>

                <div className="flex flex-col gap-3 border-t pt-10 sm:flex-row sm:items-center">
                    <p className="text-muted-foreground me-auto">{t('Le détail figure dans les conditions d’utilisation.')}</p>
                    <Link href={`${route('terms')}#donnees`} className={secondaryButton}>
                        {t('Conditions d’utilisation')}
                    </Link>
                    <Link href={route('signup')} className={primaryButton}>
                        {t('Créer mon espace')}
                    </Link>
                </div>
            </div>
        </SiteLayout>
    );
}
