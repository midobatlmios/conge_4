<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\RetentionRules;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the register of processing activities (loi 09-08): what the
 * company does with personal data, for whom, how long. The app proposes one
 * per module (defaults()); the Administrateur corrects them and adds others.
 *
 * @property string|null $key
 * @property string $name
 * @property string $purpose
 * @property string $legal_basis
 * @property string $people
 * @property string $data
 * @property string $recipients
 * @property string|null $retention null: written from the company's periods
 * @property string $security
 * @property string|null $transfers
 * @property bool $sensitive
 * @property string|null $cndp_number
 * @property \Illuminate\Support\Carbon|null $cndp_filed_on
 */
class ProcessingActivity extends Model
{
    use BelongsToCompany;

    protected $fillable = ['key', 'name', 'purpose', 'legal_basis', 'people', 'data', 'recipients', 'retention', 'security', 'transfers', 'sensitive', 'cndp_number', 'cndp_filed_on'];

    /** @var array<string, string> */
    protected $casts = ['sensitive' => 'boolean', 'cndp_filed_on' => 'date:Y-m-d'];

    /**
     * The current company's register. The app's proposals are written on first
     * use, and again when a later version of the app adds one.
     *
     * @return Collection<int, self>
     */
    public static function register(): Collection
    {
        $company = app(\App\Support\CurrentCompany::class)->get();
        $offered = (array) ($company->cndp_steps['offered'] ?? []);
        $new = array_diff_key(self::defaults(), array_flip($offered));
        if ($new !== []) {
            foreach ($new as $key => $values) {
                self::query()->firstOrCreate(['key' => $key], $values);
            }
            // One the company deleted is not proposed again.
            $company->forceFill(['cndp_steps' => [...(array) $company->cndp_steps, 'offered' => array_keys(self::defaults())]])->save();
        }

        return self::query()->orderBy('id')->get();
    }

    /** How long, as written by the company or from its periods. */
    public function retentionText(): string
    {
        return $this->retention ?? self::defaultRetention($this->key);
    }

    /** @return array<string, mixed> */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'purpose' => $this->purpose,
            'legal_basis' => $this->legal_basis,
            'people' => $this->people,
            'data' => $this->data,
            'recipients' => $this->recipients,
            'retention' => $this->retention,
            'retention_text' => $this->retentionText(),
            'security' => $this->security,
            'transfers' => $this->transfers,
            'sensitive' => $this->sensitive,
            'cndp_number' => $this->cndp_number,
            'cndp_filed_on' => $this->cndp_filed_on?->toDateString(),
        ];
    }

    private static function defaultRetention(?string $key): string
    {
        $r = array_map(RetentionRules::years(...), RetentionRules::all());

        return match ($key) {
            'staff' => "{$r['personal_data_years']} après le départ de l'employé.".(($sooner = RetentionRules::documentsText()) ? " Supprimés plus tôt : {$sooner}." : ''),
            'discipline' => "{$r['personal_data_years']} après le départ de l'employé.",
            'leave' => "Certificats médicaux : {$r['medical_certificates_years']} après l'arrêt. Historique des congés : rendu anonyme {$r['anonymize_after_years']} après le départ.",
            'time', 'payroll', 'career' => "Rendu anonyme {$r['anonymize_after_years']} après le départ de l'employé ; les montants et les heures restent, sans identité.",
            'recruitment' => "Candidatures non retenues : {$r['candidates_years']} après leur réception. Candidature d'une personne embauchée : {$r['personal_data_years']} après son départ.",
            'health' => "Visites médicales : {$r['personal_data_years']} après le départ. Accidents du travail : {$r['anonymize_after_years']} après le départ.",
            'log' => 'Conservé tant que l\'entreprise utilise l\'application : une entrée du journal ne peut être ni modifiée ni supprimée.',
            default => 'À préciser.',
        };
    }

    /** @return array<string, array<string, mixed>> */
    private static function defaults(): array
    {
        $contract = 'Exécution du contrat de travail et obligations légales de l\'employeur.';
        $security = 'Accès par compte personnel et par rôle ; double authentification possible ; journal des accès ; données sensibles chiffrées en base ; documents hors du dossier public.';
        $staff = 'Salariés, stagiaires et anciens salariés.';

        return [
            'staff' => ['name' => 'Dossier administratif du personnel', 'purpose' => 'Tenir le dossier de chaque salarié : contrat, pièces justificatives, attestations, matériel confié, départ.', 'legal_basis' => $contract, 'people' => $staff,
                'data' => 'Identité, coordonnées, matricule, CIN, n° CNSS, situation familiale, RIB, contact d\'urgence, contrats, documents déposés, matériel remis.', 'recipients' => 'Service RH ; service paie en lecture seule.', 'security' => $security],
            'leave' => ['name' => 'Congés et absences', 'purpose' => 'Gérer les demandes, les soldes, la validation et les arrêts maladie.', 'legal_basis' => $contract, 'people' => $staff,
                'data' => 'Dates, type et durée des congés, commentaires, justificatifs, certificats médicaux.', 'recipients' => 'Service RH ; responsable (sans les justificatifs) ; collègues (dates seulement) ; CNSS pour les arrêts maladie.', 'security' => $security, 'sensitive' => true],
            'time' => ['name' => 'Temps de travail et planning', 'purpose' => 'Organiser les équipes et suivre les heures travaillées, supplémentaires et les absences.', 'legal_basis' => $contract, 'people' => 'Salariés et stagiaires.',
                'data' => 'Horaires prévus, équipe, heures d\'arrivée et de départ, corrections demandées.', 'recipients' => 'Service RH et paie ; responsable ; collègues de l\'équipe (planning).', 'security' => $security],
            'payroll' => ['name' => 'Paie et déclarations', 'purpose' => 'Établir les bulletins, les déclarations CNSS et l\'état annuel des salaires, rembourser les frais, suivre les prêts et avances.', 'legal_basis' => $contract, 'people' => 'Salariés et anciens salariés.',
                'data' => 'Salaire, primes, cotisations, impôt, situation familiale, CIN, n° CNSS, RIB, retraite et mutuelle, prêts, notes de frais.', 'recipients' => 'Service paie et RH ; CNSS, administration fiscale, banque, organismes de retraite et de mutuelle.', 'security' => $security],
            'career' => ['name' => 'Carrière, évaluation et formation', 'purpose' => 'Mener les entretiens annuels, suivre les objectifs, les compétences, les promotions et le plan de formation.', 'legal_basis' => $contract, 'people' => 'Salariés.',
                'data' => 'Évaluations, objectifs, souhaits, compétences, formations suivies, évolutions de poste et de salaire.', 'recipients' => 'Service RH ; responsable ; organismes de formation (inscriptions).', 'security' => $security],
            'recruitment' => ['name' => 'Recrutement', 'purpose' => 'Recevoir et étudier les candidatures, organiser les entretiens.', 'legal_basis' => 'Consentement du candidat, donné sur le formulaire de candidature.', 'people' => 'Candidats.',
                'data' => 'Nom, e-mail, téléphone, message, CV, comptes rendus d\'entretien.', 'recipients' => 'Service RH ; responsable du poste.', 'security' => $security],
            'health' => ['name' => 'Santé au travail', 'purpose' => 'Suivre les visites médicales obligatoires et déclarer les accidents du travail.', 'legal_basis' => 'Obligations légales de l\'employeur.', 'people' => 'Salariés.',
                'data' => 'Dates de visite, conclusion d\'aptitude (jamais un diagnostic), aménagements, circonstances et lésions des accidents, arrêts.', 'recipients' => 'Service RH uniquement ; assureur et inspection du travail pour les accidents.', 'security' => $security, 'sensitive' => true],
            'discipline' => ['name' => 'Procédures disciplinaires', 'purpose' => 'Conduire les procédures prévues par le Code du travail et en garder la preuve.', 'legal_basis' => 'Obligations légales de l\'employeur.', 'people' => 'Salariés.',
                'data' => 'Faits reprochés, convocation, procès-verbal d\'entretien, décision.', 'recipients' => 'Comptes Administrateur et RH uniquement ; inspection du travail le cas échéant.', 'security' => $security, 'sensitive' => true],
            'log' => ['name' => 'Journal des accès et sécurité', 'purpose' => 'Savoir qui a consulté ou modifié les données d\'une personne, et protéger les comptes.', 'legal_basis' => 'Obligation de sécurité (loi 09-08) et intérêt légitime de l\'employeur.', 'people' => 'Utilisateurs de l\'application.',
                'data' => 'Compte, action, personne concernée, date, adresse IP.', 'recipients' => 'Administrateur uniquement.', 'security' => 'Entrées numérotées et chaînées : toute modification se voit ; contrôle chaque nuit.'],
        ];
    }
}
