import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PlatformLayout from '@/layouts/platform-layout';
import { Head, Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

interface HelpProps {
    billing: {
        monthly_price: number;
        yearly_price: number;
        payment_days: number;
        read_only_after_days: number;
        closure_days: number;
    };
    inactiveAfterDays: number;
}

type Topic = { title: string; steps: ReactNode[]; link?: { href: string; label: string } };

/** "Aide" of the platform administration (8.39): how the platform runs, in French. */
export default function PlatformHelp({ billing, inactiveAfterDays }: HelpProps) {
    const topics: Topic[] = [
        {
            title: 'Le tableau de bord',
            steps: [
                'Entreprises : toutes celles qui ne sont pas fermées, actives et suspendues.',
                'Employés actifs : les comptes non désactivés. Revenu mensuel estimé : entreprises actives seulement, la formule annuelle ramenée au mois.',
                `« À risque » : entreprises actives dont personne n’a utilisé l’espace depuis ${inactiveAfterDays} jours. Les mêmes que le filtre « Inactives » de la liste.`,
            ],
            link: { href: route('platform.dashboard'), label: 'Tableau de bord' },
        },
        {
            title: 'Les entreprises',
            steps: [
                'La liste se filtre par statut, formule et activité, et se recherche par nom ou par identifiant (le sous-domaine, quand il y en a).',
                'La fiche d’une entreprise montre son utilisation par module, les connexions et ses factures : des chiffres, jamais les données personnelles de ses employés.',
                'Suspendre coupe l’accès à tout l’espace (page « Espace suspendu »), y compris pour les logiciels connectés par une clé, et arrête ses rappels et ses factures ; réactiver remet tout en marche.',
                'La démo publique (statut « Démo publique ») n’est pas un client : ni facture, ni rappel, ni place dans les chiffres. Elle est en lecture seule et reconstruite chaque nuit par demo:refresh ; on la retrouve dans la liste avec ce filtre.',
            ],
            link: { href: route('platform.companies.index'), label: 'Entreprises' },
        },
        {
            title: 'Factures',
            steps: [
                `Chaque jour, la plateforme émet les factures dues. Au mois : le 1er, ${billing.monthly_price} DH par compte ouvert pendant le mois écoulé. À l’année : ${billing.yearly_price} DH × 12 par compte actif au début de l’année, puis un « complément » pour les comptes ajoutés, au prorata des mois restants.`,
                'Les numéros (FA-AAAA-NNNNN) se suivent pour toute la plateforme. Une facture n’est jamais émise deux fois.',
                `Échéance : ${billing.payment_days} jours. Le PDF reprend les coordonnées de l’entreprise au jour de l’émission.`,
            ],
        },
        {
            title: 'Paiements et lecture seule',
            steps: [
                'Il n’y a pas de paiement en ligne : sur la fiche de l’entreprise, « Marquer payée » avec la date, le moyen et la référence. Une erreur se corrige en annulant le paiement.',
                `Une facture impayée ${billing.read_only_after_days} jours après son échéance met l’espace en lecture seule (consulter et exporter, sans rien modifier), avec un bandeau. Le paiement enregistré, tout revient aussitôt.`,
            ],
        },
        {
            title: 'Accès du support',
            steps: [
                'Seulement si l’Administrateur de l’entreprise l’a autorisé (« Protection des données », de 1 à 7 jours) : « Voir en tant que support » sur sa fiche ouvre son espace.',
                'La visite est en lecture seule et dure une heure au plus. Chaque étape est inscrite dans le journal des accès de l’entreprise, avec votre nom.',
                'Le journal de chaque entreprise est vérifié chaque nuit (« audit:verify »). S’il a été modifié en dehors de l’application, une alerte arrive dans Sentry avec le numéro de la première entrée touchée.',
            ],
        },
        {
            title: 'Fermeture d’un compte',
            steps: [
                `L’Administrateur télécharge ses données puis ferme le compte depuis « Abonnement ». La suppression a lieu ${billing.closure_days} jours plus tard ; il peut annuler d’ici là.`,
                'À la date prévue, tout est supprimé sauf les factures. L’entreprise passe au statut « Fermée » et son espace ne s’ouvre plus.',
            ],
        },
        {
            title: 'Avec ou sans nom de domaine',
            steps: [
                'Avec un domaine, chaque entreprise a son adresse (atlas.mondomaine.ma) et cette administration est à admin.mondomaine.ma.',
                'Sans domaine (adresse gratuite *.laravel.cloud), tout partage une seule adresse : l’e-mail de connexion ouvre l’espace de l’entreprise, et cette administration est à /plateforme.',
                'Le jour où vous avez un domaine : mettez-le dans APP_URL. Les entreprises gardent leurs données ; leur identifiant devient leur sous-domaine.',
            ],
        },
        {
            title: 'Tâches planifiées',
            steps: [
                'reminders:send (jours ouvrés, 8 h) : rappels aux responsables et aux RH.',
                'invoices:generate (chaque jour, 5 h) : factures du jour. Pour rattraper un jour manqué : php artisan invoices:generate --date=AAAA-MM-JJ.',
                'companies:delete-closed (chaque jour, 3 h) : supprime les comptes fermés arrivés à échéance (--dry-run pour voir sans supprimer).',
                'Nouvel administrateur de la plateforme : php artisan platform:admin.',
            ],
        },
    ];

    return (
        <PlatformLayout>
            <Head title="Aide" />
            <div className="max-w-4xl space-y-6">
                <div>
                    <h1 className="text-2xl font-semibold">Aide</h1>
                    <p className="text-muted-foreground mt-1 text-sm">Le fonctionnement de la plateforme, pour ses administrateurs.</p>
                </div>
                {topics.map((topic) => (
                    <Card key={topic.title} className="gap-2 py-4">
                        <CardHeader className="px-4">
                            <CardTitle className="text-base">{topic.title}</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 px-4 text-sm">
                            <ol className="list-decimal space-y-1 ps-5">
                                {topic.steps.map((step, i) => (
                                    <li key={i}>{step}</li>
                                ))}
                            </ol>
                            {topic.link && (
                                <Link href={topic.link.href} className="inline-block text-sm underline">
                                    {topic.link.label} →
                                </Link>
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </PlatformLayout>
    );
}
