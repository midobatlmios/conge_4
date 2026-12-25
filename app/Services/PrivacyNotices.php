<?php

namespace App\Services;

use App\Enums\ApiPermission;
use App\Models\ApiKey;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\PrivacyAcceptance;
use App\Models\PrivacyNotice;
use App\Support\CurrentCompany;
use App\Support\RetentionRules;
use Illuminate\Support\Facades\DB;

/**
 * The information notice (loi 09-08 art. 5; content: CNDP délibération
 * n° 298-AU-2014, art. 7): its text, and its versions (privacy_notices).
 *
 * Every change of the text shown is a new version. Everyone reads it again
 * (companies.privacy_notice_required) only when its substance changed: the
 * app's own text (TEXT_VERSION), the retention periods or where data is kept,
 * not the contact or the CNDP number.
 *
 * To change the text: edit content(), add one to TEXT_VERSION.
 */
class PrivacyNotices
{
    /** 1: before T4. 2: says what is mandatory, and transfers abroad. */
    public const TEXT_VERSION = 2;

    /** Where the company says its data is kept (companies.cndp_steps.hosting). */
    public const HOSTING = ['maroc' => 'Au Maroc', 'etranger' => 'Hors du Maroc, en tout ou partie'];

    /** What the API gives of an employee's record (Api\EmployeeController). */
    private const RECORD = 'nom, matricule, e-mail professionnel, poste, département, site, responsable, dates d\'entrée et de sortie';

    /** The version in force, written first if the text changed. For the current company. */
    public function current(Company $company): PrivacyNotice
    {
        $notice = DB::transaction(function () use ($company) {
            // One at a time: two requests must not write the same number.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $latest = PrivacyNotice::query()->latest('number')->first();

            // Accounts from before the versions accepted the older text.
            if ($latest === null && $company->privacy_text_version === 1) {
                $latest = $this->write($company, 1, 1, true);
                $since = PrivacyAcceptance::query()->min('accepted_at');
                $latest->forceFill(['created_at' => $since ?? now()])->save();
            }

            $content = $this->content($company);
            if ($latest === null || $latest->content != $content) {
                $mustAccept = $latest === null || $latest->substance !== $this->substance($company);
                $latest = $this->write($company, ($latest->number ?? 0) + 1, self::TEXT_VERSION, $mustAccept);
                if ($mustAccept) {
                    $company->privacy_notice_required = $latest->number;
                }
            }

            $company->privacy_text_version = self::TEXT_VERSION;
            if ($company->isDirty()) {
                $company->save();
            }

            return $latest;
        });
        // The caller's copy, often the current company's, knows the new version too.
        $company->refresh();

        return $notice;
    }

    /**
     * Whether connecting a program (T7) has everyone accept the notice again:
     * the company's first one ever, or its first that reads why people are
     * away. The same comparison as current(), as if the key were there already.
     */
    public function connectionMustBeAccepted(bool $reasons): bool
    {
        $connections = array_values(array_unique([...$this->connections(), 'program', ...($reasons ? ['reasons'] : [])]));

        return PrivacyNotice::query()->latest('number')->value('substance')
            !== $this->substance(app(CurrentCompany::class)->get(), connections: $connections);
    }

    /**
     * "Logiciel de paie (Préparer la paie ; prestataire : Cabinet Alami)": a
     * connected program (T7) in the Administrateur's words, for the notice and the register.
     */
    public static function program(ApiKey $key): string
    {
        return "{$key->name} (".rtrim($key->purpose, ' .;').($key->provider === null ? '' : " ; prestataire : {$key->provider}").')';
    }

    /**
     * What a connected program reads about someone, said to them: "votre nom,
     * votre matricule et vos demandes de congé, sans le motif des absences".
     */
    public static function reads(ApiKey $key, bool $detailed = true): string
    {
        $data = collect([
            ...($key->allows(ApiPermission::Employees)
                ? ['votre fiche professionnelle'.($detailed ? ' ('.self::RECORD.')' : '')]
                : ['votre nom', 'votre matricule']),
            ...($key->allows(ApiPermission::Leaves) ? ['vos demandes de congé'] : []),
            ...($key->allows(ApiPermission::Absences) ? ['vos jours d\'absence'] : []),
            ...($key->allows(ApiPermission::Balances) ? ['votre solde de congés'] : []),
        ])->join(', ', ' et ');

        return $data.match (true) {
            ! $key->allows(ApiPermission::Leaves) && ! $key->allows(ApiPermission::Absences) => '',
            $key->allows(ApiPermission::Reasons) => ', avec le motif des absences, maladie comprise',
            default => ', sans le motif des absences',
        };
    }

    private function write(Company $company, int $number, int $textVersion, bool $mustAccept): PrivacyNotice
    {
        return PrivacyNotice::create([
            'number' => $number, 'content' => $this->content($company, $textVersion),
            'substance' => $this->substance($company, $textVersion), 'must_accept' => $mustAccept,
        ]);
    }

    /**
     * What connecting programs (T7) made true once and for all: keys are never
     * deleted. Which ones work today only changes the text.
     *
     * @return list<string> 'program': one was connected; 'reasons': one was told why people are away
     */
    private function connections(): array
    {
        $keys = ApiKey::query()->get(['id', 'permissions']);

        return array_keys(array_filter([
            'program' => $keys->isNotEmpty(),
            'reasons' => $keys->contains(fn (ApiKey $key) => $key->allows(ApiPermission::Reasons)),
        ]));
    }

    /** @param  list<string>|null  $connections  null: the company's own */
    private function substance(Company $company, int $textVersion = self::TEXT_VERSION, ?array $connections = null): string
    {
        // Version 1 always told the default periods.
        $periods = $textVersion === 1 ? config('conge.retention') : RetentionRules::all($company);

        $told = [$textVersion, $periods, $textVersion === 1 ? null : $company->hosting()];
        // Only when set: without any, notices accepted before T5 still count.
        if ($textVersion !== 1 && ($documents = RetentionRules::documents($company)) !== []) {
            ksort($documents);
            $told[] = $documents;
        }
        // The same for a company that never connected a program (T7).
        if ($textVersion !== 1 && ($connections ??= $this->connections()) !== []) {
            $told[] = $connections;
        }

        return hash('sha256', (string) json_encode($told));
    }

    /** @return list<array{title: string, blocks: list<array{text?: string, items?: list<string>}>}> */
    private function content(Company $company, int $textVersion = self::TEXT_VERSION): array
    {
        $settings = CompanySetting::current();
        $name = $settings->name ?: $company->name;
        $address = trim(($settings->address ?? '').', '.($settings->city ?? ''), ', ');
        $contact = $settings->privacy_contact ?: $settings->email;
        $old = $textVersion === 1;
        $r = array_map(RetentionRules::years(...), $old ? config('conge.retention') : RetentionRules::all($company));

        $cndp = match (true) {
            $old && $settings->cndp_number => "Traitement déclaré à la Commission nationale de contrôle de la protection des données à caractère personnel (CNDP) sous le n° {$settings->cndp_number}.",
            $old => 'Traitement déclaré à la Commission nationale de contrôle de la protection des données à caractère personnel (CNDP) (numéro de déclaration à compléter par le service RH).',
            (bool) $settings->cndp_number => "Traitement notifié à la Commission nationale de contrôle de la protection des données à caractère personnel (CNDP), récépissé n° {$settings->cndp_number}.",
            default => 'Référence du récépissé de la Commission nationale de contrôle de la protection des données à caractère personnel (CNDP) : à compléter par le service RH.',
        };

        $sections = [
            ['title' => 'Responsable du traitement', 'blocks' => [
                ['text' => $name.($address === '' ? '' : ", {$address}").', pour la gestion de son personnel.'.($contact ? " Contact pour vos données : {$contact}." : '')],
                ['text' => $cndp],
            ]],
            ['title' => 'Pourquoi vos données sont utilisées', 'blocks' => [
                ['items' => [
                    'gérer vos congés et absences (demandes, soldes, validation, calendrier d\'équipe) ;',
                    'organiser et suivre le temps de travail (horaires, planning des équipes, pointage) ;',
                    'préparer la paie et les déclarations sociales (CNSS) ;',
                    'établir vos attestations de travail et de salaire ;',
                    'tenir votre dossier administratif (contrat, pièces justificatives, matériel confié) ;',
                    'suivre les visites médicales du travail, les accidents du travail et les procédures disciplinaires.',
                ]],
                ['text' => 'Ces traitements sont nécessaires à l\'exécution de votre contrat de travail et aux obligations légales de l\'employeur.'],
            ]],
            ['title' => 'Quelles données', 'blocks' => [
                ['items' => [
                    'identité et contact : nom, e-mail professionnel, téléphone et e-mail personnels, adresse, contact d\'urgence ;',
                    'données administratives : matricule, CIN, n° CNSS, date et lieu de naissance, situation familiale, RIB ;',
                    'vie professionnelle : poste, département, responsable, contrats, salaire, retraite et mutuelle, prêts et avances, notes de frais, formations, entretiens annuels, attestations ;',
                    'congés et absences, avec leurs justificatifs ;',
                    'horaires de travail, équipe et pointages ;',
                    'procédures disciplinaires : faits, entretien et décision, consultés par le seul service RH ;',
                    'données de santé : certificats médicaux des arrêts maladie, conclusions d\'aptitude des visites médicales du travail (jamais un diagnostic) et accidents du travail, consultés par le seul service RH.',
                ]],
                ['text' => 'CIN, n° CNSS, RIB, adresse, téléphones, e-mail personnel et salaires sont chiffrés dans la base de données.'],
            ]],
            $old ? null : ['title' => 'Ce qui est obligatoire', 'blocks' => [
                ['text' => 'Votre identité, votre CIN, votre n° CNSS, votre RIB et votre situation familiale sont demandés pour établir votre contrat, votre paie et vos déclarations : sans eux, le service RH ne peut pas les établir correctement.'],
                ['text' => 'Le téléphone et l\'e-mail personnels, le contact d\'urgence et les commentaires libres sont facultatifs : ne pas les donner n\'a aucune conséquence pour vous.'],
            ]],
            ['title' => 'Qui y a accès', 'blocks' => [
                ['items' => [
                    'le service RH (comptes Administrateur et RH) ; la paie en lecture seule ;',
                    'votre responsable : vos demandes de congé, votre planning, vos corrections de pointage, vos notes de frais et vos entretiens annuels, sans vos justificatifs d\'absence ni votre dossier personnel ;',
                    'vos collègues : votre nom, poste et département (organigramme) et vos dates d\'absence, sans leur motif ; ceux de votre équipe ou de votre département voient aussi vos heures prévues (planning).',
                ]],
                ...($old ? [] : $this->connectedPrograms()),
                ['text' => 'Chaque consultation ou modification de vos données par une autre personne est enregistrée dans un journal.'],
            ]],
            $old ? null : ['title' => 'Où sont vos données', 'blocks' => [
                ['text' => match ($company->hosting()) {
                    'maroc' => 'Vos données sont hébergées au Maroc.',
                    'etranger' => 'Vos données sont hébergées ou traitées, en tout ou partie, hors du Maroc (hébergement ou envoi des e-mails). Ce transfert doit être notifié à la CNDP.',
                    default => 'Le lieu d\'hébergement de vos données est à préciser par le service RH. Tout transfert hors du Maroc doit être notifié à la CNDP.',
                }],
            ]],
            ['title' => 'Combien de temps', 'blocks' => [
                ['items' => array_values(array_filter([
                    "certificats médicaux : {$r['medical_certificates_years']} après l'arrêt ;",
                    "données personnelles, dossier, attestations, visites médicales et dossiers disciplinaires : {$r['personal_data_years']} après votre départ ;",
                    ! $old && ($sooner = RetentionRules::documentsText($company)) ? "certains documents de votre dossier sont supprimés plus tôt après votre départ ({$sooner}) ;" : null,
                    "accidents du travail et bons de matériel : {$r['anonymize_after_years']} après votre départ ;",
                    "historique des congés, du temps de travail et de la paie : conservé pour les obligations comptables, puis rendu anonyme {$r['anonymize_after_years']} après votre départ.",
                ]))],
            ]],
            ['title' => 'Vos droits (loi 09-08)', 'blocks' => [
                ['text' => 'Vous pouvez accéder à vos données (bouton « Télécharger mes données » ci-dessous), en demander la rectification au service RH et vous opposer, pour des motifs légitimes, à un traitement qui n\'est pas obligatoire. Vous pouvez aussi saisir la CNDP (www.cndp.ma).'],
            ]],
        ];

        return array_values(array_filter($sections));
    }

    /**
     * The programs connected today (T7): what for, who runs them, and what each reads.
     *
     * @return list<array{text?: string, items?: list<string>}> Empty without any
     */
    private function connectedPrograms(): array
    {
        $keys = ApiKey::query()->working()->orderBy('name')->orderBy('id')->get();
        if ($keys->isEmpty()) {
            return [];
        }

        // A key and the one about to replace it: one program.
        $programs = $keys->map(fn (ApiKey $key) => self::program($key).' : '.self::reads($key, detailed: false))->unique()->values();

        return [
            ['text' => 'Logiciels connectés par l\'entreprise : ils lisent les données indiquées, sans pouvoir les modifier.'],
            ['items' => $programs->map(fn (string $program, int $i) => $program.($i === $programs->count() - 1 ? '.' : ' ;'))->all()],
            // Once, however many programs read it.
            ...($keys->contains(fn (ApiKey $key) => $key->allows(ApiPermission::Employees))
                ? [['text' => 'Votre fiche professionnelle : '.self::RECORD.'.']] : []),
        ];
    }
}
