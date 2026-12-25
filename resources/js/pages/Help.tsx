import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { usePermissions } from '@/lib/roles';
import { useOnPremise, useSingleAddress } from '@/lib/single-address';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { ReactNode } from 'react';

type Topic = { title: string; steps: ReactNode[]; link?: { href: string; label: string } };
type Guide = { id: string; title: string; intro: string; topics: Topic[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tableau de bord', href: '/dashboard' },
    { title: 'Aide', href: '/aide' },
];

/** Where employees sign in: the space's own address, or the one page everyone shares (useSingleAddress). */
const SIGN_IN = 'Vos employés se connectent à l’adresse de votre espace (votre sous-domaine), et seulement là.';
const SIGN_IN_SINGLE = 'Vos employés se connectent sur la même page que vous : leur e-mail ouvre l’espace de votre entreprise, et aucun autre.';

const FIRST_STEP = 'Confirmez votre adresse e-mail avec le lien reçu à l’inscription.';

/** Topics that don't exist on a client's own server, and the one that replaces them (useOnPremise). */
const ONLINE_ONLY = ['Abonnement et factures', 'Facture impayée', 'Accès du support', 'Récupérer ses données, fermer le compte'];
const ON_PREMISE_DATA: Guide['topics'][number] = {
    title: 'Sauvegarder et récupérer ses données',
    steps: [
        'L’application est installée sur votre serveur : votre service informatique la sauvegarde, la restaure et la met à jour, avec le guide d’installation.',
        '« Protection des données » → « Télécharger toutes les données (ZIP) » : un ZIP avec un fichier CSV par table et tous les documents (sans les mots de passe). Les données protégées (CIN, RIB, salaires…) y sont en clair : gardez-le dans un endroit sûr. Ce fichier ne remplace pas une sauvegarde.',
    ],
    link: { href: '/admin/privacy', label: 'Protection des données' },
};

/** The user guide (French), by role. Each topic links to the screen it describes. */
const GUIDES: Guide[] = [
    {
        id: 'administrateur',
        title: 'Administrateur',
        intro: 'L’espace de votre entreprise : sa mise en route, son abonnement et ses données.',
        topics: [
            {
                title: 'Premiers pas',
                steps: [
                    FIRST_STEP,
                    'Le tableau de bord affiche une liste « Premiers pas » : coordonnées de l’entreprise, départements, horaires, employés (un par un ou par import Excel), puis invitations. Chaque étape se coche toute seule une fois faite.',
                    SIGN_IN,
                ],
                link: { href: '/admin/company', label: 'Entreprise' },
            },
            {
                title: 'Abonnement et factures',
                steps: [
                    'Le prix dépend du nombre d’employés actifs : au mois, ou à l’année (moins cher, payé d’avance). Un employé désactivé libère sa place.',
                    'Au mois : une facture le 1er pour chaque compte ouvert pendant le mois écoulé. À l’année : une facture au début de l’année, puis un « complément » si vous ajoutez des employés, pour les mois restants.',
                    'Changer de formule prend effet au prochain renouvellement. « Abonnement » montre la formule, les prochaines factures (estimation) et vos factures en PDF avec leur statut.',
                ],
                link: { href: '/admin/abonnement', label: 'Abonnement' },
            },
            {
                title: 'Facture impayée',
                steps: [
                    'Chaque facture est à payer sous 15 jours. Une facture encore impayée 15 jours après son échéance met l’espace en lecture seule : tout le monde peut se connecter, consulter et exporter, mais plus rien créer ni modifier.',
                    'Un bandeau l’indique en haut de chaque page. Tout redevient normal dès que le paiement est enregistré.',
                ],
            },
            {
                title: 'Accès du support',
                steps: [
                    '« Protection des données » → « Accès du support de la plateforme » : autorisez le support de la plateforme à voir votre espace, de 1 à 7 jours. Vous pouvez retirer l’accès à tout moment.',
                    'Le support voit l’espace en lecture seule, une heure au plus par visite ; chaque visite et chaque donnée consultée sont inscrites dans le journal des accès. Il ne peut pas télécharger l’export complet.',
                ],
                link: { href: '/admin/privacy', label: 'Protection des données' },
            },
            {
                title: 'Journal des accès',
                steps: [
                    '« Protection des données » → « Journal des accès » : qui a consulté ou modifié les données de qui, et quand. Personne ne peut le modifier, vous non plus.',
                    'Chaque entrée est numérotée et liée à la précédente. En haut de la page, « Journal intact » confirme que rien n’a été changé ; sinon, la première entrée touchée est indiquée. La plateforme fait aussi cette vérification chaque nuit.',
                    '« Exporter (Excel) » reprend les filtres choisis (5 000 entrées au plus) et ajoute une feuille « Vérification » avec l’empreinte de la dernière entrée. Gardez ce fichier : il prouve plus tard que le journal n’a pas été réécrit.',
                ],
                link: { href: '/admin/privacy/log', label: 'Journal des accès' },
            },
            {
                title: 'Sécurité des connexions',
                steps: [
                    '« Sécurité des connexions » : rendez la double authentification obligatoire pour les comptes Administrateur, RH et Paie, ou pour tout le monde. Chacun la met en place à sa prochaine page, avec une application gratuite sur son téléphone.',
                    'Vous y réglez aussi la longueur des mots de passe, leur durée de validité et le blocage après des essais manqués.',
                    'Téléphone perdu et plus de code de récupération ? « Gérer les employés » → menu de la personne → « Réinitialiser la double authentification ». Vérifiez d’abord que la demande vient bien d’elle. Gardez deux Administrateurs : personne ne peut réinitialiser la sienne.',
                ],
                link: { href: '/admin/securite', label: 'Sécurité des connexions' },
            },
            {
                title: 'Connecter un logiciel (API)',
                steps: [
                    '« Connexions API » : un logiciel de paie, une pointeuse ou un tableau de bord peut lire vos employés, vos congés, vos absences et vos soldes, sans rien pouvoir modifier. CIN, numéro CNSS, RIB, salaires, certificats et dossiers disciplinaires ne sont jamais accessibles.',
                    '« Connecter un logiciel » : dites à quoi il sert et ne cochez que les données dont il a besoin. « Motif des absences » peut révéler une maladie : gardez-le pour la paie. Une clé par logiciel, pour pouvoir en retirer une sans couper les autres.',
                    'La clé ne s’affiche qu’une fois. Copiez-la, puis donnez-la à votre prestataire par un moyen sûr, avec le lien vers la documentation.',
                    'Votre notice d’information dira quels logiciels lisent des données. Au premier, chacun devra l’accepter de nouveau. Si le logiciel sert à autre chose que la gestion du personnel, demandez d’abord l’autorisation de la CNDP.',
                    'La page montre la dernière utilisation de chaque clé et ses appels sur 30 jours ; le journal des accès garde sa première lecture de chaque jour. Vous êtes prévenu avant la fin d’une clé. Un doute ? « Retirer » la coupe tout de suite.',
                ],
                link: { href: '/admin/api', label: 'Connexions API' },
            },
            {
                title: 'Récupérer ses données, fermer le compte',
                steps: [
                    '« Abonnement » → « Télécharger toutes les données (ZIP) » : un ZIP avec un fichier CSV par table et tous les documents (sans les mots de passe). Les données protégées (CIN, RIB, salaires…) y sont en clair : gardez-le dans un endroit sûr.',
                    '« Fermer le compte », avec votre mot de passe : les données sont supprimées 30 jours plus tard. D’ici là, vous pouvez annuler la fermeture.',
                    'Les factures sont conservées par la plateforme, pour sa comptabilité.',
                ],
                link: { href: '/admin/abonnement', label: 'Abonnement' },
            },
        ],
    },
    {
        id: 'employe',
        title: 'Employé',
        intro: 'Ce que chaque salarié fait dans l’application.',
        topics: [
            {
                title: 'Demander un congé',
                steps: [
                    'Espace employé → « Nouvelle demande » : choisissez le type, les dates (demi-journées possibles) et un commentaire.',
                    'Le nombre de jours ouvrés est calculé tout de suite, hors week-ends et jours fériés. Un avertissement orange signale un dépassement de votre solde : la demande part quand même, mais les RH ne pourront pas l’accepter en l’état.',
                    'Mariage, naissance, décès : joignez le justificatif (vous pouvez l’ajouter après).',
                    'Votre responsable valide d’abord, puis les RH décident. Vous êtes prévenu par notification et par e-mail.',
                ],
                link: { href: '/dashboard', label: 'Ouvrir mon espace' },
            },
            {
                title: 'Arrêt maladie',
                steps: [
                    'Déclarez-le dans les 48 heures (type « Congé maladie »), avec le certificat médical.',
                    'Il ne réduit pas vos jours de congé ; les RH s’occupent du dossier CNSS.',
                ],
            },
            {
                title: 'Annuler un congé accepté',
                steps: [
                    'Dans « Mes demandes », « Demander l’annulation » tant que le congé n’a pas commencé. Les RH décident ; les jours vous sont rendus.',
                ],
            },
            {
                title: 'Protéger son compte',
                steps: [
                    'Paramètres → « Double authentification » : scannez le code QR avec une application d’authentification, puis entrez le code affiché. À chaque connexion, un code du téléphone est demandé après le mot de passe.',
                    'Gardez les codes de récupération dans un endroit sûr : ils servent si vous perdez votre téléphone. Sinon, demandez aux RH de la réinitialiser.',
                ],
                link: { href: '/settings/two-factor', label: 'Double authentification' },
            },
            {
                title: 'Pointer',
                steps: [
                    'Sur votre espace : « Pointer l’arrivée » en commençant, « Pointer le départ » en partant (le lendemain matin après une nuit). L’heure est celle du serveur.',
                    'Un oubli ou une erreur ? « Mes pointages » → « Corriger » sur le jour concerné, avec le motif. Votre responsable valide.',
                ],
                link: { href: '/pointage', label: 'Mes pointages' },
            },
            {
                title: 'Voir ses heures de travail',
                steps: [
                    '« Planning », si votre entreprise travaille en équipes : vos deux prochaines semaines, puis la semaine de votre équipe et de votre département. Une notification vous prévient de chaque changement.',
                    'Une journée à échanger ? Demandez à votre responsable ou au service RH : personne ne change ses propres jours.',
                ],
                link: { href: '/planning', label: 'Planning' },
            },
            {
                title: 'Entretien annuel',
                steps: [
                    'Quand la campagne est ouverte : « Entretiens annuels » → remplissez votre auto-évaluation.',
                    'Après l’évaluation de votre responsable, lisez-la, ajoutez un commentaire si vous le souhaitez et signez.',
                    'Vos objectifs de l’année sont dans « Mes objectifs ».',
                ],
                link: { href: '/evaluations', label: 'Entretiens annuels' },
            },
            {
                title: 'Documents, attestations, bulletins',
                steps: [
                    'Paramètres → « Mes attestations » : demandez une attestation de travail ou de salaire, puis téléchargez-la une fois délivrée. Son QR code permet à la banque ou au consulat de vérifier qu’elle est authentique ; seules vos initiales y sont affichées.',
                    'Paramètres → « Mes bulletins » : vos bulletins de paie, une fois la paie du mois validée, et le récapitulatif de chaque année terminée (revenus et impôt retenu). Plus bas : vos prêts et avances avec ce qu’il reste à rembourser, votre retraite et votre mutuelle.',
                    'Paramètres → « Données personnelles » et « Mes documents » : votre dossier (lecture seule ; une erreur ? signalez-la aux RH).',
                ],
                link: { href: '/settings/attestations', label: 'Mes attestations' },
            },
            {
                title: 'Se faire rembourser des frais',
                steps: [
                    '« Notes de frais » → « Créer la note » (un déplacement, un mois), puis ajoutez chaque dépense avec la photo ou le PDF du justificatif.',
                    '« Envoyer pour validation » : votre responsable accepte, puis les RH. En cas de refus, le motif s’affiche ; corrigez et renvoyez.',
                    'Le montant accepté est ajouté à votre prochain bulletin, sans cotisations ni impôt. Une dépense au-dessus du plafond de sa catégorie est remboursée jusqu’au plafond.',
                ],
                link: { href: '/notes-de-frais', label: 'Notes de frais' },
            },
            {
                title: 'Formations et compétences',
                steps: [
                    '« Formations » : vos sessions à venir et passées, et vos compétences de 1 (débutant) à 4 (expert). Une inscription vous est notifiée.',
                    'Un besoin de formation ? Parlez-en pendant l’entretien annuel : les RH le retrouvent dans le plan de formation.',
                ],
                link: { href: '/formations', label: 'Formations' },
            },
            {
                title: 'Langue et calendrier',
                steps: [
                    'Choisissez Français, العربية ou English en haut de la page ; votre choix est gardé sur votre compte.',
                    'Paramètres → « Calendrier » : abonnez Outlook, Google Agenda ou votre téléphone à vos congés.',
                ],
            },
        ],
    },
    {
        id: 'responsable',
        title: 'Responsable d’équipe',
        intro: 'Pour les personnes qui encadrent une équipe.',
        topics: [
            {
                title: 'Valider les demandes de l’équipe',
                steps: [
                    '« Mon équipe » : validez ou refusez (un refus est définitif ; une validation transmet la demande aux RH).',
                    'Le calendrier montre qui est absent, pour éviter que toute l’équipe parte en même temps.',
                ],
                link: { href: '/equipe', label: 'Mon équipe' },
            },
            {
                title: 'Arrivée et départ d’un membre de l’équipe',
                steps: [
                    'Les tâches qui vous reviennent (accueil, objectifs de la période d’essai, passation, entretien de départ) s’affichent sur votre tableau de bord : cochez-les une fois faites.',
                ],
            },
            {
                title: 'Pendant vos congés',
                steps: [
                    '« Mon équipe » → « Délégation » : confiez la validation à un collègue pour vos dates d’absence. Il reçoit les demandes et les rappels.',
                ],
            },
            {
                title: 'Planning de l’équipe',
                steps: [
                    '« Planning » : cliquez sur un jour, à partir d’aujourd’hui, pour donner à un membre de votre équipe d’autres heures, un repos ou un jour en plus (payé en heures supplémentaires). Il est prévenu.',
                    'Un jour de congé accepté ne se change pas ici. Un jour passé se corrige par le service RH.',
                ],
                link: { href: '/planning', label: 'Planning' },
            },
            {
                title: 'Corrections de pointage',
                steps: ['« Corrections de pointage » : acceptez (le pointage du jour est remplacé) ou refusez avec un motif.'],
                link: { href: '/pointage/corrections', label: 'Corrections de pointage' },
            },
            {
                title: 'Entretiens annuels',
                steps: [
                    'Après l’auto-évaluation, évaluez chaque objectif de l’année, donnez votre appréciation, fixez 3 à 5 objectifs pour l’année suivante (100 % au total).',
                    'Vous pouvez recommander une promotion ou une augmentation : seuls les RH la voient et décident.',
                ],
            },
            {
                title: 'Notes de frais et compétences',
                steps: [
                    '« Notes de frais », « À valider » : ouvrez la note, vérifiez les justificatifs, puis acceptez (elle passe aux RH) ou refusez avec un motif.',
                    '« Formations », « Compétences de mon équipe » : fixez le niveau de chacun, de 1 à 4. Il est visible par l’employé.',
                ],
                link: { href: '/notes-de-frais', label: 'Notes de frais' },
            },
            {
                title: 'Recrutement',
                steps: [
                    'Si vous êtes responsable d’une offre : « Recrutement » → consultez les candidats et les CV, évaluez les entretiens. Les RH décident.',
                ],
            },
        ],
    },
    {
        id: 'rh',
        title: 'Ressources humaines',
        intro: 'Mise en service, puis le travail de chaque jour, de chaque mois et de chaque année.',
        topics: [
            {
                title: 'Mise en service (une fois)',
                steps: [
                    '« Entreprise » : raison sociale, adresse, ICE, RC, CNSS, signataire, logo et couleur (imprimés sur les attestations et bulletins).',
                    '« Sites » (si plusieurs implantations), « Départements », puis « Jours fériés » : ajoutez les fêtes religieuses de l’année.',
                    '« Gérer les employés » → « Importer depuis Excel » avec le modèle fourni, puis envoyez les invitations.',
                    'L’import commence par une simulation : rien n’est enregistré, et chaque ligne est annoncée créée, mise à jour, déjà à jour ou rejetée. Corrigez le fichier, ou importez les lignes valides ; le fichier des rejets donne la colonne et le motif, corrigez-le et renvoyez-le tel quel.',
                    'Le même fichier peut être importé plusieurs fois : personne n’est créé en double. « Derniers imports » garde les chiffres de chaque import ; les fichiers de rejets sont supprimés après 30 jours.',
                    'Vous démarrez en cours d’année ? Remplissez aussi dans le fichier « Report année précédente » et « Congés déjà pris cette année » : l’application y ajoute les jours acquis depuis le 1er janvier. Ces deux colonnes ne servent que l’année du passage.',
                    'Dans chaque fiche : contrat (type, salaire, période d’essai), données personnelles (CIN, CNSS, RIB…).',
                    '« Pointage » → Horaires : les heures de l’entreprise et la date de début du pointage. Vous travaillez en équipes ? Voir « Horaires, équipes et planning » ci-dessous.',
                    '« Protection des données » : réglez les durées de conservation, puis suivez les démarches auprès de la CNDP (demande d’autorisation, lieu des données) et notez leurs dates.',
                    '« Protection des données » → « Registre des traitements » : relisez les textes proposés, corrigez-les selon vos pratiques, puis exportez-les en PDF ou Excel.',
                    'La notice change quand vous modifiez les durées ou le lieu des données : chaque employé la relit et l’accepte à sa prochaine connexion. Un nouveau contact ou n° CNDP ne redemande rien.',
                    'Les suppressions ne sont jamais automatiques : la page liste ce qui est arrivé à échéance et vous confirmez. Une personne anonymisée n’a plus de nom nulle part, sauf dans le journal des accès ; les montants de ses bulletins restent.',
                ],
                link: { href: '/admin/company', label: 'Entreprise' },
            },
            {
                title: 'Chaque jour',
                steps: [
                    '« Vue d’ensemble » : absents, demandes à traiter, contrats et documents qui expirent, dossiers CNSS, échéances légales (accidents, visites médicales, procédures), matériel à récupérer, pointage du jour, anniversaires.',
                    '« Gérer les demandes » : décision finale sur les congés, dossiers CNSS des arrêts maladie de 4 jours ou plus (30 jours pour déposer).',
                    '« Attestations » : délivrez ou refusez les demandes. Une erreur dans une attestation délivrée ? « Révoquer » : la page de vérification de son QR code indique alors qu’elle n’est plus valable.',
                ],
                link: { href: '/admin/overview', label: 'Vue d’ensemble' },
            },
            {
                title: 'Dossiers et documents',
                steps: [
                    'Sur la fiche d’un employé, « Dossier documents » : ajoutez un fichier avec son type, sa date, sa date d’expiration et des étiquettes. Le crayon modifie ces informations sans renvoyer le fichier.',
                    'Une CIN renouvelée ? « Remplacer » : le nouveau fichier devient le document actuel et l’alerte d’expiration suit ses dates. L’ancien reste dans « Anciennes versions ».',
                    '« Documents » cherche dans tous les dossiers : intitulé, type, étiquette, nom du fichier ou de l’employé. Le texte à l’intérieur des fichiers n’est pas lu.',
                    'L’employé voit ses documents actuels, pas les anciennes versions ; elles sont dans l’export de ses données.',
                    'L’Administrateur peut garder un type de document moins longtemps que le dossier : « Protection des données », « Durées par type de document du dossier ».',
                ],
                link: { href: '/admin/documents', label: 'Documents' },
            },
            {
                title: 'Horaires, équipes et planning',
                steps: [
                    '« Horaires et équipes » sert à ceux qui n’ont pas les heures de l’entreprise : un horaire donne les heures d’une journée (de nuit aussi), un cycle les répète, une équipe suit un cycle. Une équipe peut être une seule personne : un gardien de nuit, un temps partiel.',
                    'Pour commencer vite : « Utiliser 2×8 », « 3×8 » ou « 3×8 continu ». Adaptez les horaires, puis « Ajouter des employés » dans chaque équipe.',
                    'Une période particulière, comme le Ramadan : créez un cycle avec ces heures, puis « Donner un cycle » avec un premier et un dernier jour. Ensuite, les heures d’avant reprennent.',
                    '« Planning » : cliquez sur un jour pour donner d’autres heures, un repos ou un jour en plus (payé en heures supplémentaires). L’employé est prévenu. Affichez la semaine sur le lieu de travail avec « PDF à afficher ».',
                    'Un changement s’applique à partir du jour choisi : les jours d’avant gardent leurs heures. Une date passée recalcule les pointages, jamais un bulletin validé.',
                    'Une équipe qui travaille les jours fériés : ces heures sont payées en plus du salaire du mois (art. 223 et 224 du Code du travail), au taux de « Taux de paie ». Faites vérifier ce calcul par votre comptable.',
                    'La page rappelle les limites du Code du travail (44 h par semaine, 10 h par jour, 8 h en équipes successives, un repos de 24 h par semaine) sans empêcher d’enregistrer.',
                ],
                link: { href: '/admin/horaires', label: 'Horaires et équipes' },
            },
            {
                title: 'Arrivées et départs',
                steps: [
                    '« Arrivées et départs » : adaptez une fois les deux modèles de tâches (qui la fait : RH, le responsable, l’employé ou une personne désignée comme l’informaticien ; délai en jours avant ou après la date d’embauche ou le dernier jour).',
                    'À l’embauche : fiche de l’employé → « Listes d’arrivée et de départ » → « Créer la liste ». Chacun voit ses tâches sur son tableau de bord et les coche ; les tâches en retard sont signalées.',
                    'Au départ : fiche → « Départ » → « Enregistrer un départ » (motif, date de notification, préavis proposé selon la catégorie et l’ancienneté, dernier jour). La liste de départ est créée et le solde de tout compte calculé.',
                    'Le solde (montants bruts) : salaire du dernier mois au prorata (0 s’il est déjà sur un bulletin validé), congés non pris × salaire ÷ 26, préavis non effectué payé, indemnité légale de licenciement (art. 53, à partir de 6 mois). Corrigez une ligne si besoin, ajoutez les autres sommes, puis « Arrêter le solde ».',
                    'Imprimez le certificat de travail et le reçu pour solde de tout compte (en deux exemplaires, signés ; l’employé peut le dénoncer dans les 60 jours). La nuit qui suit le dernier jour, le compte est désactivé et le contrat se termine.',
                    'Faites vérifier les montants par votre comptable : le calcul suit le Code du travail mais ne remplace pas un conseil juridique.',
                ],
                link: { href: '/admin/arrivees-departs', label: 'Arrivées et départs' },
            },
            {
                title: 'Matériel confié aux employés',
                steps: [
                    '« Matériel » : ajoutez une fois chaque ordinateur, téléphone, badge, véhicule ou jeu de clés, avec son numéro.',
                    '« Remettre à un employé » : cochez tout ce qui est remis ce jour et son état. Sur la fiche de l’employé, imprimez le « Bon de remise », faites-le signer, puis joignez l’exemplaire signé.',
                    'Au retour : « Enregistrer le retour » avec l’état (ou « Perdu ou non rendu », qui le sort du parc), puis le bon de restitution. Dans la liste de départ, la tâche « matériel » se coche seule quand tout est rendu.',
                ],
                link: { href: '/admin/materiel', label: 'Matériel' },
            },
            {
                title: 'Sanctions disciplinaires',
                steps: [
                    '« Dossiers disciplinaires » → « Ouvrir un dossier » : la sanction envisagée, la date des faits, celle où vous les avez constatés, et des faits précis.',
                    'Pour une mise à pied, ou à partir du deuxième blâme en 12 mois, l’employé doit être entendu dans les 8 jours, assisté s’il le souhaite : convocation à imprimer, puis « Enregistrer l’entretien » et procès-verbal signé dont il reçoit une copie. S’il refuse, saisissez l’inspecteur du travail (article 62).',
                    'Décision : motifs, et dates pour une mise à pied (8 jours au plus, non payés, déduits du bulletin). Remettez-la dans les 48 heures, en main propre contre reçu ou en recommandé, puis notez la remise.',
                    'Joignez les exemplaires signés : ce sont vos preuves. L’employé, son responsable et la Paie ne voient pas ces dossiers. En cas de doute, demandez un avis juridique avant de sanctionner.',
                ],
                link: { href: '/admin/disciplinaire', label: 'Dossiers disciplinaires' },
            },
            {
                title: 'Visites médicales et accidents du travail',
                steps: [
                    '« Santé au travail » : les visites à prévoir (embauche, tous les 12 mois, reprise). Au départ, saisissez la dernière visite de chacun. « Planifier » prévient l’employé ; après la visite, notez l’aptitude, jamais un diagnostic.',
                    'Accident : enregistrez-le dès que vous êtes informé. L’application rappelle chaque matin la déclaration à l’assureur (5 jours), l’information de la direction régionale de l’emploi (5 jours après) et l’envoi des certificats médicaux (48 heures).',
                    'Ces délais viennent d’un guide de la loi 18-12 : faites-les confirmer par votre assureur.',
                ],
                link: { href: '/admin/sante-travail', label: 'Santé au travail' },
            },
            {
                title: 'Retraite (CIMR) et mutuelle',
                steps: [
                    '« Retraite et mutuelle » → « Ajouter un régime » : recopiez de votre contrat la part salariale et la part patronale (en % du salaire, en % de la part au-dessus du plafond CNSS, ou en montant fixe). Un régime par catégorie si les taux diffèrent.',
                    '« Ajouter des adhérents » : cochez les employés et la date d’adhésion. Le crayon : numéro d’adhérent et date de fin.',
                    'La paie retient la part salariale (déduite du revenu imposable) et ajoute la part patronale au coût employeur, du mois d’adhésion au mois de fin.',
                    'Faites vérifier par votre comptable les taux et la déduction de l’impôt.',
                ],
                link: { href: '/admin/retraite-mutuelle', label: 'Retraite et mutuelle' },
            },
            {
                title: 'Prêts et avances sur salaire',
                steps: [
                    '« Prêts et avances » → « Nouveau prêt ou avance ». Un prêt est retenu chaque mois jusqu’au remboursement complet ; une avance, en une fois.',
                    'Le Code du travail (art. 386) limite les retenues pour prêt à un dixième du salaire : l’application compte tous les prêts ensemble, sur le salaire net. Si le salaire du mois baisse, la retenue baisse aussi et le reste est reporté.',
                    'L’employé rend l’argent autrement ? « Remboursement direct ». Paie peut aussi reporter la retenue d’un mois sur le bulletin.',
                    'Au départ d’un employé, la somme encore due est signalée sur sa fiche ; elle n’est pas retirée du solde de tout compte : convenez du remboursement par écrit.',
                ],
                link: { href: '/admin/prets', label: 'Prêts et avances' },
            },
            {
                title: 'Chaque mois : la paie',
                steps: [
                    'Paie prépare le mois dans « Bulletins de paie ». Vous validez ensuite (une autre personne que celle qui a préparé).',
                    'Une fois validés, les bulletins sont visibles par les employés.',
                ],
                link: { href: '/admin/payslips', label: 'Bulletins de paie' },
            },
            {
                title: 'Plan de formation',
                steps: [
                    '« Plan de formation » : les formations de l’année, leur budget et leurs sessions. Plus bas, les besoins notés en entretien annuel : liez chacun à une formation, ou créez-la.',
                    'Dans une session : inscrivez les participants (ceux qui ont exprimé le besoin sont signalés), puis notez la présence à partir du premier jour. Si la formation développe une compétence, le niveau atteint va dans la matrice.',
                    '« Remboursement OFPPT » : suivez le dossier (à déposer, déposé, remboursé). L’application ne calcule ni le taux ni le plafond : ils sont fixés par l’OFPPT, à vérifier auprès de sa cellule CSF, comme la date limite affichée.',
                    '« Compétences » : la liste des compétences suivies et le niveau de chaque employé.',
                ],
                link: { href: '/admin/formations', label: 'Plan de formation' },
            },
            {
                title: 'Notes de frais',
                steps: [
                    '« Suivi des notes de frais » : fixez d’abord les catégories et leurs plafonds (aucun plafond au départ).',
                    'Après le responsable, vous décidez. Vous pouvez changer le montant accepté de chaque dépense, sans dépasser le montant dépensé.',
                    'Une note acceptée part sur le prochain bulletin préparé ou recalculé. « Remboursée hors paie » : pour un virement ou des espèces, elle ne va alors plus sur un bulletin.',
                ],
                link: { href: '/admin/notes-de-frais', label: 'Suivi des notes de frais' },
            },
            {
                title: 'Chaque année',
                steps: [
                    'Dès l’annonce officielle : ajoutez les fêtes religieuses dans « Jours fériés » (sans cocher « chaque année »).',
                    '« Campagnes d’entretiens » : ouvrez la campagne, suivez l’avancement, clôturez les entretiens signés, traitez les recommandations (« Appliquer » ouvre l’évolution de carrière pré-remplie).',
                    '« Indicateurs RH », année en cours : « Prévision au 31 décembre » liste les employés qui, à leur rythme, auront encore au moins 5 jours (reportés sur l’année suivante, ou restants à la fin de leur contrat) ou perdront des jours reportés. En octobre, chaque responsable reçoit une fois cette liste pour son équipe.',
                    '« Couverture des équipes », « Prévision des absences » : jours d’arrêt maladie et de congés planifiés attendus ce mois-ci et les deux suivants par département, d’après les mêmes mois des années passées (moyenne et fourchette, à partir de 2 ans d’historique). Les 3 derniers mois montrent la prévision faite à l’époque à côté du réel, pour juger de sa fiabilité.',
                    '« Recrutement et rémunération » (Administrateur, RH) : entonnoir de recrutement par offre (candidats arrivés à chaque étape, part qui passe à la suivante, jours médians entre les deux ; « Où en sont les candidats » reprend les colonnes du tableau de recrutement), masse salariale par département comparée aux mêmes mois de l’année précédente, et salaire médian et quartiles par poste. Un poste de moins de 5 personnes n’est pas affiché seul : ses titulaires sont regroupés par catégorie (cadre, employé, ouvrier), elle aussi affichée à partir de 5 personnes. Aucun salaire individuel n’apparaît.',
                    '« Couverture des équipes » (Administrateur, RH) : part de chaque département absente par jour sur les 3 prochains mois (congés acceptés et demandes en attente). Réglez le seuil d’alerte (30 % par défaut) : au-delà, le responsable et les RH voient un avertissement avant de valider une demande.',
                    '« Absences répétées » (Administrateur, RH) : score de Bradford de chaque employé sur 52 semaines (arrêts² × jours) et arrêts courts collés à un week-end ou un jour férié. Une invitation à en parler, jamais une sanction ; chaque consultation est enregistrée dans le journal des accès.',
                    '« Indicateurs RH » : graphiques mois par mois (effectif avec embauches et départs, absentéisme, masse salariale) au-dessus des tableaux, mêmes chiffres que le bilan de l’année en Excel ou PDF. Le bilan reprend aussi la masse salariale par département comparée à l’année précédente et, pour l’année en cours, la prévision des soldes, la couverture des équipes, la prévision des absences, l’entonnoir de recrutement et l’écart des salaires (mêmes chiffres que leurs pages). Un bilan filtré par département ou site ne garde que la prévision des soldes ; celui du rôle Paie ne contient pas les pages réservées à l’Administrateur et aux RH.',
                    'Les jours non pris sont reportés au 1er janvier et expirent le 31 mars.',
                ],
                link: { href: '/admin/reviews', label: 'Campagnes d’entretiens' },
            },
            {
                title: 'Recruter',
                steps: [
                    '« Recrutement » → « Nouvelle offre », puis « Publier » : elle apparaît sur la page carrières publique (/carrieres).',
                    'Faites avancer les candidats d’étape en étape, planifiez les entretiens.',
                    '« Embaucher » crée le compte, le dossier, le contrat, range le CV et envoie l’invitation.',
                ],
                link: { href: '/recrutement', label: 'Recrutement' },
            },
            {
                title: 'Évolution de carrière',
                steps: [
                    'Dans la fiche d’un employé : « Nouveau changement » (promotion, augmentation, mutation). Le dossier et le contrat sont mis à jour ; l’historique est gardé.',
                ],
            },
        ],
    },
    {
        id: 'paie',
        title: 'Paie',
        intro: 'Préparer la paie du mois et fournir les fichiers au comptable.',
        topics: [
            {
                title: 'Préparer le mois',
                steps: [
                    '« Bulletins de paie » → choisissez le mois → « Préparer la paie » : un bulletin par employé ayant un salaire sur son contrat.',
                    'Le crayon sur chaque bulletin : jours sans solde et absences, heures supplémentaires et jours fériés travaillés (repris du pointage), primes et indemnités (imposables ou non), avances.',
                    'La CIMR, la mutuelle, les prêts et les avances enregistrés par les RH sont retenus tout seuls. Pour reporter une mensualité, mettez 0 sur le bulletin : ne ressaisissez jamais un prêt à la main.',
                    '« Recalculer » relit les dossiers sans perdre vos saisies ; puis « Envoyer pour validation ».',
                ],
                link: { href: '/admin/payslips', label: 'Bulletins de paie' },
            },
            {
                title: 'Pour le comptable et la CNSS',
                steps: [
                    '« Journal + CNSS (Excel) » : journal de paie et liste CNSS du mois.',
                    '« Fichier CNSS » : fichier de déclaration à vérifier sur Damancom avant envoi.',
                    '« Export paie » : jours de congé, absences et heures supplémentaires par employé.',
                ],
            },
            {
                title: 'Déclaration annuelle (état 9421)',
                steps: [
                    '« Déclaration annuelle IR », en janvier et février : les montants de l’année par personne, repris des bulletins validés. Complétez d’abord ce qui est signalé (mois non validés, CIN, N° CNSS, adresse).',
                    'Saisissez les codes de la DGI (commune, taux de frais professionnels) et la date de chaque versement mensuel de l’IR, puis téléchargez le fichier XML ou l’Excel pour le comptable.',
                    'Importez le fichier sur Simpl-IR et contrôlez le brouillon : le format suit une version ancienne du cahier des charges. La déclaration n’est déposée qu’une fois validée et signée sur Simpl-IR, avant le 1er mars.',
                    'Les soldes de tout compte sont payés hors bulletin : ajoutez leur part imposable à la main.',
                ],
                link: { href: '/admin/declaration-ir', label: 'Déclaration annuelle IR' },
            },
            {
                title: 'À savoir',
                steps: [
                    'Les taux CNSS, AMO et IR dépendent de l’année du bulletin. Ceux des lois de finances publiées sont déjà saisis (le barème de l’IR change chaque année jusqu’en 2031) ; l’Administrateur les contrôle et les modifie dans « Taux de paie ».',
                    'Faites-les vérifier par votre comptable chaque année en janvier.',
                ],
            },
        ],
    },
];

/** "Aide": the user guide, the reader's own role first, printable. */
export default function Help() {
    const can = usePermissions();
    const { auth } = usePage<SharedData>().props;
    const isManager = Boolean((auth.user as { is_manager?: boolean }).is_manager);
    const isAdmin = (auth.user as { role?: string }).role === 'admin';
    const single = useSingleAddress();
    const onPremise = useOnPremise();
    const all = onPremise
        ? GUIDES.map((g) =>
              g.id !== 'administrateur'
                  ? g
                  : {
                        ...g,
                        intro: 'L’espace de votre entreprise : sa mise en route, sa sécurité et ses données.',
                        topics: [...g.topics.filter((topic) => !ONLINE_ONLY.includes(topic.title)), ON_PREMISE_DATA].map((topic) => ({
                            ...topic,
                            steps: topic.steps.filter((step) => step !== FIRST_STEP),
                        })),
                    },
          )
        : GUIDES;
    const visible = all.filter(
        (g) =>
            g.id === 'employe' ||
            (g.id === 'administrateur' && isAdmin) ||
            (g.id === 'responsable' && (isManager || can.manage_hr)) ||
            (g.id === 'rh' && can.manage_hr) ||
            (g.id === 'paie' && can.view_hr),
    );
    // The reader's main role first.
    const order = can.manage_hr
        ? ['rh', 'paie', 'responsable', 'employe']
        : can.view_hr
          ? ['paie', 'employe']
          : isManager
            ? ['responsable', 'employe']
            : ['employe'];
    // The Administrateur's own guide comes before everything else.
    const rank = (id: string) => (id === 'administrateur' ? -1 : order.indexOf(id));
    const guides = [...visible].sort((a, b) => rank(a.id) - rank(b.id));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Aide')} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{t('Aide')}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Guide d’utilisation, selon votre rôle.</p>
                    </div>
                    <Button variant="outline" onClick={() => window.print()} className="print:hidden">
                        <Printer className="me-2 h-4 w-4" /> {t('Imprimer')}
                    </Button>
                </div>

                <nav aria-label="Sommaire" className="flex flex-wrap gap-2 print:hidden">
                    {guides.map((g) => (
                        <a key={g.id} href={`#${g.id}`} className="hover:bg-accent rounded-md border px-3 py-1 text-sm">
                            {g.title}
                        </a>
                    ))}
                </nav>

                {guides.map((guide) => (
                    <section key={guide.id} id={guide.id} className="break-inside-avoid-page space-y-3">
                        <div>
                            <h2 className="text-xl font-semibold">{guide.title}</h2>
                            <p className="text-muted-foreground text-sm">{guide.intro}</p>
                        </div>
                        {guide.topics.map((topic) => (
                            <Card key={topic.title} className="break-inside-avoid gap-2 py-4">
                                <CardHeader className="px-4">
                                    <CardTitle className="text-base">{topic.title}</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2 px-4 text-sm">
                                    <ol className="list-decimal space-y-1 ps-5">
                                        {topic.steps.map((step, i) => (
                                            <li key={i}>{single && step === SIGN_IN ? SIGN_IN_SINGLE : step}</li>
                                        ))}
                                    </ol>
                                    {topic.link && (
                                        <Link href={topic.link.href} className="inline-block text-sm underline print:hidden">
                                            {topic.link.label} →
                                        </Link>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </section>
                ))}
            </div>
        </AppLayout>
    );
}
