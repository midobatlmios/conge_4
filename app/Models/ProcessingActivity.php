<?php

namespace App\Models;

use App\Enums\ApiPermission;
use App\Models\Concerns\BelongsToCompany;
use App\Services\PrivacyNotices;
use App\Support\RetentionRules;
use Carbon\CarbonInterface;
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

    /** The entry about connected programs (T7): which ones is always read from their keys. */
    private const PROGRAMS = 'api';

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
        $defaults = self::defaults();
        // Nothing to register before the first program is connected.
        if (! ApiKey::query()->exists()) {
            unset($defaults[self::PROGRAMS]);
        }
        $new = array_diff_key($defaults, array_flip($offered));
        if ($new !== []) {
            foreach ($new as $key => $values) {
                self::query()->firstOrCreate(['key' => $key], $values);
            }
            // One the company deleted is not proposed again.
            $company->forceFill(['cndp_steps' => [...(array) $company->cndp_steps, 'offered' => array_keys($defaults)]])->save();
        }

        return self::query()->orderBy('id')->get();
    }

    /** How long, as written by the company or from its periods. */
    public function retentionText(): string
    {
        return $this->retention ?? self::defaultRetention($this->key);
    }

    /** As written by the company, followed by its connected programs (T7) for the entry about them. */
    public function recipientsText(): string
    {
        return implode("\n", [$this->recipients, ...($this->key === self::PROGRAMS ? self::programs() : [])]);
    }

    /** Also once a connected program was told why people are away: sickness is health data. */
    public function isSensitive(): bool
    {
        return $this->sensitive || ($this->key === self::PROGRAMS
            && ApiKey::query()->get(['id', 'permissions'])->contains(fn (ApiKey $key) => $key->allows(ApiPermission::Reasons)));
    }

    /**
     * Every program ever connected, those working today first: they may have kept what they read.
     *
     * @return list<string>
     */
    private static function programs(): array
    {
        $day = fn (?CarbonInterface $at) => $at?->copy()->setTimezone(config('conge.reminders.timezone'))->format('d/m/Y');

        return ApiKey::query()->orderBy('id')->get()
            ->sortBy(fn (ApiKey $key) => $key->state() !== ApiKey::ACTIVE)
            ->map(function (ApiKey $key) use ($day) {
                // Revoked after it had expired: it read nothing in between.
                $end = $key->revoked_at?->lt($key->expires_on) ? $key->revoked_at : $key->expires_on;

                return '- '.PrivacyNotices::program($key).' : '.mb_strtolower($key->permissionsText()).'. '
                    .($key->state() === ApiKey::ACTIVE
                        ? "Connecté depuis le {$day($key->created_at)}, clé valable jusqu'au {$day($end)}."
                        : "Connecté du {$day($key->created_at)} au {$day($end)}.")
                    .($key->cndp_authorised_on ? " Autorisation de la CNDP du {$day($key->cndp_authorised_on)}." : '');
            })->values()->all();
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
            'recipients_text' => $this->recipientsText(),
            'retention' => $this->retention,
            'retention_text' => $this->retentionText(),
            'security' => $this->security,
            'transfers' => $this->transfers,
            'sensitive' => $this->isSensitive(),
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
            self::PROGRAMS => 'L\'application n\'en garde pas de copie : seulement la liste des logiciels, leurs dates et le nombre de leurs appels. Chaque logiciel garde ce qu\'il a lu selon ses propres durées, à fixer avec celui qui le gère.',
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
            // Only offered once a program is connected (register()).
            self::PROGRAMS => ['name' => 'Logiciels connectés', 'purpose' => 'Transmettre à d\'autres logiciels de l\'entreprise les données du personnel dont ils ont besoin (paie, pointage, contrôle d\'accès…).',
                'legal_basis' => 'Selon le logiciel : exécution du contrat de travail, obligations légales ou intérêt légitime de l\'employeur. Un logiciel dont la finalité principale n\'est pas la gestion du personnel demande une autorisation distincte de la CNDP (délibération n° 298-AU-2014, article 11 ; loi 09-08, article 12 §1 f).', 'people' => $staff,
                'data' => 'Selon ce que l\'Administrateur accorde à chaque logiciel : nom, matricule, e-mail professionnel, poste, département, site, responsable, dates d\'entrée et de sortie ; demandes de congé ; jours d\'absence ; soldes de congés. Le motif des absences, maladie comprise, demande un accord à part. Jamais : CIN, n° CNSS, RIB, salaire, adresse, justificatifs.',
                'recipients' => 'Les logiciels ci-dessous, en lecture seule, et ceux qui les gèrent.',
                'security' => 'Une clé par logiciel, donnée par l\'Administrateur, limitée dans le temps et retirable à tout moment ; seule son empreinte est conservée ; appels comptés ; première lecture de chaque jour, par type de données, inscrite au journal des accès.'],
        ];
    }
}
