import SiteLayout from '@/layouts/site-layout';
import { useT } from '@/lib/i18n';
import { useSingleAddress } from '@/lib/single-address';
import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface Props {
    prices: { monthly: number; yearly: number };
    contact: string | null;
}

function Part({ id, title, children }: { id?: string; title: string; children: ReactNode }) {
    return (
        <section id={id} className="scroll-mt-20">
            <h2 className="mb-3 text-xl font-semibold">{title}</h2>
            <div className="text-muted-foreground grid gap-3 leading-relaxed">{children}</div>
        </section>
    );
}

/**
 * Terms of use and the personal data notice, accepted at sign-up. Legal text
 * stays in French (like PDFs); the page frame follows the visitor's language.
 */
export default function Terms({ prices, contact }: Props) {
    const t = useT();
    const single = useSingleAddress();

    return (
        <SiteLayout>
            <Head title={t('Conditions d’utilisation')} />
            <article lang="fr" dir="ltr" className="mx-auto grid max-w-3xl gap-10 px-5 py-16 md:px-8">
                <header className="grid gap-3">
                    <h1 className="text-4xl font-semibold tracking-tight">Conditions d’utilisation</h1>
                    <p className="text-muted-foreground">
                        Ces conditions s’appliquent à toute entreprise qui crée un espace sur la plateforme. Les accepter est nécessaire pour créer un
                        espace.
                    </p>
                </header>

                <Part title="1. Le service">
                    <p>
                        La plateforme met à disposition de chaque entreprise un espace en ligne{single ? '' : ', à sa propre adresse'}, pour gérer les
                        congés, le pointage, le dossier des employés, la paie, les évaluations, le recrutement et les indicateurs RH.
                    </p>
                    <p>
                        La personne qui crée l’espace en devient l’administrateur. Elle déclare agir pour le compte de l’entreprise et être autorisée
                        à l’engager.
                    </p>
                </Part>

                <Part title="2. Prix et paiement">
                    <p>
                        Le prix est de {prices.monthly} DH par employé actif et par mois en paiement mensuel, ou de {prices.yearly} DH par employé
                        actif et par mois en paiement annuel, réglé pour l’année au début de celle-ci. Un employé est actif s’il a un compte ouvert
                        pendant le mois.
                    </p>
                    <p>
                        Une facture non réglée 15 jours après son échéance fait passer l’espace en lecture seule : les utilisateurs peuvent se
                        connecter, consulter et exporter, mais plus créer ni modifier. Le paiement rétablit l’accès complet.
                    </p>
                </Part>

                <Part title="3. Les responsabilités de l’entreprise">
                    <p>
                        L’entreprise décide des données qu’elle saisit sur ses employés et de leur usage : elle en est le responsable de traitement au
                        sens de la loi 09-08 et accomplit les formalités auprès de la CNDP. Elle informe ses employés, notamment au moyen de la notice
                        de confidentialité affichée dans l’application.
                    </p>
                    <p>
                        Elle choisit des mots de passe sûrs, ne donne accès qu’aux personnes qui en ont besoin et vérifie les bulletins, fichiers CNSS
                        et attestations avant de les utiliser.
                    </p>
                </Part>

                <Part id="donnees" title="4. Données personnelles (loi 09-08)">
                    <p>
                        <strong className="text-foreground">Les données des employés</strong> sont traitées pour le compte de l’entreprise
                        (sous-traitant), uniquement pour fournir le service. Elles restent séparées de celles des autres entreprises et ne sont ni
                        vendues, ni utilisées à d’autres fins.
                    </p>
                    <p>
                        <strong className="text-foreground">Les données de la personne qui crée l’espace</strong> (nom, adresse e-mail) servent à
                        gérer le compte, la facturation et les échanges sur le service. Elles sont conservées tant que l’espace existe.
                    </p>
                    <p>
                        Le suivi de la plateforme ne porte que sur des chiffres d’usage (nombre d’employés, de demandes, de connexions), sans
                        consulter les données personnelles. Un accès d’assistance n’est possible que si l’administrateur de l’entreprise l’autorise,
                        pour une durée limitée et en lecture seule, et il est inscrit au registre des accès de l’entreprise.
                    </p>
                    <p>
                        Chaque personne dispose d’un droit d’accès, de rectification et d’opposition. Les employés l’exercent auprès de leur
                        entreprise ; la personne qui crée l’espace{contact ? <> à l’adresse {contact}</> : null}.
                    </p>
                </Part>

                <Part title="5. Fermeture de l’espace">
                    <p>
                        L’entreprise peut fermer son espace à tout moment. Elle peut d’abord exporter toutes ses données ; elles sont ensuite
                        supprimées au bout de 30 jours.
                    </p>
                </Part>
            </article>
        </SiteLayout>
    );
}
