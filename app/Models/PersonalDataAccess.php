<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\AuditChain;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One access to someone else's personal data (loi 09-08): who viewed or
 * changed what, and when. Written by the app, read by the Administrateur only,
 * never edited: entries are chained by their hashes (AuditChain), a change made
 * outside the app shows. People looking at their own data are not logged.
 *
 * @property int $number Its place in the company's log, from 1.
 * @property int|null $actor_id
 * @property int|null $subject_id
 * @property string $action
 * @property string|null $detail
 * @property string|null $previous_hash
 * @property string $hash
 */
class PersonalDataAccess extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    /** What each action means, for the log page. */
    public const ACTIONS = [
        'view_file' => 'Consultation de la fiche',
        'update_profile' => 'Modification des données personnelles',
        'update_contract' => 'Modification d\'un contrat',
        'career_change' => 'Évolution de carrière (promotion, salaire, mutation)',
        'open_document' => 'Ouverture d\'un document du dossier',
        'add_document' => 'Ajout d\'un document au dossier',
        'edit_document' => 'Modification des informations d\'un document du dossier',
        'replace_document' => 'Nouvelle version d\'un document du dossier',
        'delete_document' => 'Suppression d\'un document du dossier',
        'open_certificate' => 'Ouverture d\'un justificatif de congé',
        'payslip_pdf' => 'Téléchargement d\'un bulletin de paie',
        'attestation_pdf' => 'Téléchargement d\'une attestation',
        'departure' => 'Départ et solde de tout compte',
        'departure_pdf' => 'Téléchargement d\'un document de départ',
        'expense_receipt' => 'Ouverture d\'un justificatif de frais',
        // Disciplinary records (7.5) and occupational health (7.7): Admin and RH only.
        'disciplinary' => 'Dossier disciplinaire',
        'disciplinary_file' => 'Ouverture d\'un document disciplinaire',
        'health' => 'Santé au travail (visite médicale, accident)',
        'health_file' => 'Ouverture d\'un document de santé au travail',
        'equipment_file' => 'Ouverture d\'un document de matériel',
        'benefit' => 'Retraite et mutuelle (adhésion)',
        'loan' => 'Prêt ou avance sur salaire',
        'income_summary' => 'Récapitulatif annuel des revenus (PDF)',
        'export' => 'Export des données',
        'import_rejects' => 'Téléchargement des rejets d\'un import',
        // Absence patterns (10.2): the list of scores, then one employee's stops.
        'absence_patterns' => 'Consultation des absences répétées',
        'absence_pattern_detail' => 'Consultation des arrêts d\'un employé (absences répétées)',
        // Sign-in security.
        'security_policy' => 'Modification des règles de connexion',
        'two_factor_reset' => 'Réinitialisation de la double authentification',
        'privacy_settings' => 'Modification des réglages de protection des données',
        'retention' => 'Application de la durée de conservation',
        'log_export' => 'Export du journal des accès',
        // Connected programs (T7): their keys, and what each one reads, once a day.
        'api_key' => 'Clé d\'un logiciel connecté',
        'api_read' => 'Lecture par un logiciel connecté',
        // Leaving the platform (8.36).
        'company_export' => 'Export complet des données de l\'entreprise',
        // The platform's support (8.32).
        'support_allow' => 'Accès du support autorisé',
        'support_revoke' => 'Accès du support retiré',
        'support_start' => 'Consultation par le support de la plateforme',
        'support_end' => 'Fin de la consultation par le support',
    ];

    protected $fillable = ['actor_id', 'subject_id', 'action', 'detail', 'ip'];

    /** @var array<string, string> */
    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new LogicException('The access log is never changed.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    /** Records an access by $actor to $subject's data (nothing when it is their own). */
    public static function record(?User $actor, ?User $subject, string $action, ?string $detail = null): void
    {
        // During a support visit (8.32) the actor is the Administrateur's account:
        // say who really looked.
        if ($support = SupportSession::name()) {
            $detail = ($detail === null ? '' : $detail.' — ').'Par le support : '.$support;
        } elseif ($actor && $subject && $actor->is($subject)) {
            return;
        }

        app(AuditChain::class)->append((new static)->forceFill([
            // The person's company, explicitly: the log outlives deleted accounts.
            'company_id' => $subject->company_id ?? $actor->company_id ?? app(CurrentCompany::class)->idOrFail(),
            'actor_id' => $actor?->id,
            'subject_id' => $subject?->id,
            'action' => $action,
            'detail' => $detail === null ? null : mb_substr($detail, 0, 255),
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]));
    }

    /** Entries keep the ids of accounts deleted since. */
    public function actorName(): string
    {
        return match (true) {
            $this->actor_id !== null => $this->actor->name ?? "Compte supprimé (n° {$this->actor_id})",
            $this->action === 'api_read' => 'Logiciel connecté',
            default => 'Système',
        };
    }

    public function subjectName(): ?string
    {
        return $this->subject_id === null ? null : ($this->subject->name ?? "Compte supprimé (n° {$this->subject_id})");
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }
}
