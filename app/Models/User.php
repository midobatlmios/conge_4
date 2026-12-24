<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $company_id
 * @property Role|null $role null when the account was loaded without it
 * @property string|null $matricule
 * @property int|null $department_id
 * @property string|null $job_title
 * @property \Illuminate\Support\Carbon|null $hire_date
 * @property int|null $manager_id
 * @property int $privacy_notice_number
 * @property float|null $remaining_days not a column: set for the leave requests page
 */
class User extends Authenticatable implements \Illuminate\Contracts\Auth\MustVerifyEmail, \Illuminate\Contracts\Translation\HasLocalePreference
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use BelongsToCompany, HasFactory, Notifiable;

    protected static function booted(): void
    {
        // Accounts made by HR, the import or a hire are vouched for by HR. Only
        // the person who signs a company up (8.25) verifies their address: the
        // sign-up sets email_verified_at to null on purpose, so it stays null.
        static::creating(function (self $user) {
            if (! array_key_exists('email_verified_at', $user->getAttributes())) {
                $user->email_verified_at = now();
            }
        });

        // For the company's password expiry (SecurityPolicy), however it was changed.
        static::saving(function (self $user) {
            if ($user->isDirty('password') && ! $user->isDirty('password_changed_at')) {
                $user->password_changed_at = now();
            }
        });

        // The proof of who accepted which version of the notice, however it was recorded.
        static::saved(function (self $user) {
            if ($user->privacy_acknowledged_at !== null && ($user->wasRecentlyCreated || $user->wasChanged(['privacy_acknowledged_at', 'privacy_notice_number']))) {
                $acceptance = PrivacyAcceptance::withoutGlobalScopes()->firstOrNew(['user_id' => $user->id, 'notice_number' => $user->privacy_notice_number ?? 1]);
                // The first time counts.
                if (! $acceptance->exists) {
                    $acceptance->forceFill(['company_id' => $user->company_id, 'accepted_at' => $user->privacy_acknowledged_at])->save();
                }
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'matricule',
        'department_id',
        'site_id',
        'job_title',
        'hire_date',
        'manager_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'password_changed_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'two_factor_last_step',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'password_changed_at' => 'datetime',
        // Two-step sign-in (App\Services\TwoFactor); the recovery codes are kept hashed.
        'two_factor_secret' => 'encrypted',
        'two_factor_recovery_codes' => 'encrypted:array',
        'two_factor_confirmed_at' => 'datetime',
        'role' => Role::class,
        'deactivated_at' => 'datetime',
        // Last sign-in (8.30), for the platform's counts.
        'last_login_at' => 'datetime',
        // Read and accepted the data protection notice (loi 09-08).
        'privacy_acknowledged_at' => 'datetime',
        'privacy_notice_number' => 'integer',
        // Former employee whose identity was erased at the end of the retention period.
        'anonymized_at' => 'datetime',
        'hire_date' => 'date:Y-m-d',
        // Opening balance (9.6): days carried in and already taken before the app, for opening_year only.
        'opening_year' => 'integer',
        'opening_carried_days' => 'float',
        'opening_taken_days' => 'float',
    ];

    /** E-mails (password reset…) in the recipient's language, not the sender's. */
    public function preferredLocale(): string
    {
        return in_array($this->locale, ['fr', 'ar', 'en'], true) ? $this->locale : 'fr';
    }

    /** @return HasMany<Demande, $this> */
    public function demandes(): HasMany
    {
        return $this->hasMany(Demande::class);
    }

    /**
     * Personal and administrative data (HR only). Never loaded into shared props.
     *
     * @return HasOne<EmployeeProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    /**
     * The employee's document folder (contract, CIN copy, diplomas…).
     *
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * Arrival and departure checklists (7.1a), newest first.
     *
     * @return HasMany<Checklist, $this>
     */
    public function checklists(): HasMany
    {
        return $this->hasMany(Checklist::class)->latest('id');
    }

    /**
     * Departures (7.1b), newest first: normally one.
     *
     * @return HasMany<Departure, $this>
     */
    public function departures(): HasMany
    {
        return $this->hasMany(Departure::class)->latest('id');
    }

    /**
     * Disciplinary cases (7.5), newest first: Admin and RH only, see DisciplinaryCase::canBeHandledBy().
     *
     * @return HasMany<DisciplinaryCase, $this>
     */
    public function disciplinaryCases(): HasMany
    {
        return $this->hasMany(DisciplinaryCase::class)->latest('id');
    }

    /**
     * Equipment handed to them (7.6), newest first.
     *
     * @return HasMany<EquipmentHandover, $this>
     */
    public function equipmentHandovers(): HasMany
    {
        return $this->hasMany(EquipmentHandover::class)->latest('handed_on')->latest('id');
    }

    /**
     * Occupational health visits (7.7), the next appointments first.
     *
     * @return HasMany<MedicalVisit, $this>
     */
    public function medicalVisits(): HasMany
    {
        return $this->hasMany(MedicalVisit::class)->orderByRaw('done_on is not null')->orderByDesc('done_on')->orderBy('planned_on');
    }

    /**
     * Workplace accidents (7.7), newest first.
     *
     * @return HasMany<WorkAccident, $this>
     */
    public function workAccidents(): HasMany
    {
        return $this->hasMany(WorkAccident::class)->latest('occurred_at');
    }

    /**
     * Employment contracts, newest first (history: CDD, renewal, CDI…).
     *
     * @return HasMany<EmploymentContract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(EmploymentContract::class)->orderByDesc('start_date');
    }

    /**
     * The contract in force: the latest one that has started, or the next one
     * if none has started yet. Uses the loaded contracts when there are.
     */
    public function currentContract(): ?EmploymentContract
    {
        $contracts = $this->contracts;

        return $contracts->first(fn (EmploymentContract $contract) => $contract->start_date->lte(today()))
            ?? $contracts->last();
    }

    /**
     * Clock-in / clock-out records, one per day.
     *
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * Corrections of clocking the employee asked for.
     *
     * @return HasMany<AttendanceCorrection, $this>
     */
    public function attendanceCorrections(): HasMany
    {
        return $this->hasMany(AttendanceCorrection::class);
    }

    /**
     * Teams they worked or will work in (7.10), newest first.
     *
     * @return HasMany<WorkTeamMember, $this>
     */
    public function workTeams(): HasMany
    {
        return $this->hasMany(WorkTeamMember::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    /**
     * Days planned differently from their usual hours (7.10), newest first.
     *
     * @return HasMany<ShiftChange, $this>
     */
    public function shiftChanges(): HasMany
    {
        return $this->hasMany(ShiftChange::class)->orderByDesc('date');
    }

    /**
     * Retirement and health insurance plans they belong to (7.8), newest first.
     *
     * @return HasMany<BenefitMembership, $this>
     */
    public function benefitMemberships(): HasMany
    {
        return $this->hasMany(BenefitMembership::class)->orderByDesc('starts_on')->orderByDesc('id');
    }

    /**
     * Loans and salary advances (7.9), newest first.
     *
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class)->orderByDesc('granted_on')->orderByDesc('id');
    }

    /**
     * Career history (promotions, raises, transfers), newest first.
     *
     * @return HasMany<CareerChange, $this>
     */
    public function careerChanges(): HasMany
    {
        return $this->hasMany(CareerChange::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    /**
     * Monthly gross salary on a given day: that of the contract in force that
     * day, as it was before any later raise on that contract. Null without a
     * contract that day or a salary on it. Uses the loaded relations when there are.
     */
    public function salaryOn(\Carbon\CarbonInterface $day): ?float
    {
        $contract = $this->contractOn($day);

        if (! $contract) {
            return null;
        }

        // The first raise after that day knows what the salary was until then.
        $later = $this->careerChanges
            ->filter(fn (CareerChange $change) => $change->contract_id === $contract->id && $change->changesSalary() && $change->effective_date->gt($day))
            ->sortBy(fn (CareerChange $change) => [$change->effective_date->toDateString(), $change->id])
            ->first();
        $salary = $later ? $later->previous_gross_salary : $contract->gross_salary;

        return $salary === null ? null : (float) $salary;
    }

    /** The contract in force on a day (from the loaded contracts), if any. */
    public function contractOn(\Carbon\CarbonInterface $day): ?EmploymentContract
    {
        return $this->contracts->first(fn (EmploymentContract $contract) => $contract->start_date->lte($day)
            && ($contract->end_date === null || $contract->end_date->gte($day)));
    }

    /**
     * Attestations de travail / de salaire asked for or issued.
     *
     * @return HasMany<Attestation, $this>
     */
    public function attestations(): HasMany
    {
        return $this->hasMany(Attestation::class);
    }

    /**
     * The site whose local holidays apply (null: national holidays only).
     *
     * @return BelongsTo<Site, $this>
     */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * The employee's line manager (any active employee).
     *
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * Employees who report to this user.
     *
     * @return HasMany<User, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id');
    }

    /** Has at least one active employee reporting to them: approves their requests first. */
    public function isManager(): bool
    {
        return $this->reports()->whereNull('deactivated_at')->exists();
    }

    /**
     * Delegations this manager gave (their approvals handed to someone else).
     *
     * @return HasMany<ApprovalDelegation, $this>
     */
    public function delegationsGiven(): HasMany
    {
        return $this->hasMany(ApprovalDelegation::class, 'manager_id')->orderBy('starts_on');
    }

    /** The person approving for this manager today, if they delegated (and that person is active). */
    public function currentDelegate(): ?User
    {
        $delegate = $this->delegationsGiven()->current()->with('delegate')->first()?->delegate;

        return $delegate?->isActive() ? $delegate : null;
    }

    /** @return list<int> Managers who delegated their approvals to this user today. */
    public function delegatingManagerIds(): array
    {
        return ApprovalDelegation::current()->where('delegate_id', $this->id)->pluck('manager_id')->all();
    }

    /** Approves someone's requests today: their own team, or a team delegated to them. */
    public function approvesRequests(): bool
    {
        return $this->isManager() || $this->delegatingManagerIds() !== [];
    }

    /**
     * Who should hear about a request waiting for this manager: the delegate during
     * a delegation (unless the request is the delegate's own), otherwise the manager.
     */
    public function approvalRecipient(?User $requester = null): User
    {
        $delegate = $this->currentDelegate();

        return $delegate && ! $delegate->is($requester) ? $delegate : $this;
    }

    /** The active manager who approves this employee's requests first, if any. */
    public function approvingManager(): ?User
    {
        $manager = $this->manager;

        return $manager && $manager->isActive() ? $manager : null;
    }

    /** Super-administrator: HR rights plus giving and removing roles. */
    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Admin or RH: changes HR data and decides on leave. */
    public function isHr(): bool
    {
        return (bool) $this->role?->managesHr();
    }

    /** Admin, RH or Paie: reads every request, employee file and the payroll export. */
    public function canViewHr(): bool
    {
        return (bool) $this->role?->viewsHr();
    }

    /**
     * Edit, reset the password of, or deactivate this account. RH only handles
     * plain employees, so it cannot take over an Admin, RH or Paie account.
     */
    public function canManageAccount(User $target): bool
    {
        return $this->isAdmin() || ($this->isHr() && $target->role === Role::User);
    }

    /** @return list<Role> Roles this user may give to an account. */
    public function assignableRoles(): array
    {
        return match (true) {
            $this->isAdmin() => Role::cases(),
            $this->isHr() => [Role::User],
            default => [],
        };
    }

    /** What the signed-in user may do, for the menus and buttons (shared with every page). */
    public function permissions(): array
    {
        return [
            'view_hr' => $this->canViewHr(),
            'manage_hr' => $this->isHr(),
            'manage_roles' => $this->isAdmin(),
            // Recruitment: HR, and anyone named hiring manager on an offer.
            'recruitment' => $this->isHr() || JobOffer::where('hiring_manager_id', $this->id)->exists(),
        ];
    }

    /** Signs in with a code after the password (App\Services\TwoFactor). */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** A deactivated account (employee who left) cannot sign in; its history is kept. */
    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** Whether they accepted the notice in a version that still counts (App\Services\PrivacyNotices). */
    public function hasAcceptedNotice(Company $company): bool
    {
        return $this->privacy_acknowledged_at !== null && ($this->privacy_notice_number ?? 1) >= $company->privacy_notice_required;
    }

    /** @param Builder<User> $query */
    public function scopeNoticeNotAccepted(Builder $query): void
    {
        $required = app(\App\Support\CurrentCompany::class)->get()->privacy_notice_required;
        $query->where(fn (Builder $q) => $q->whereNull('privacy_acknowledged_at')->orWhere('privacy_notice_number', '<', $required));
    }

    /** @param Builder<User> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /** Whether this user is the only active administrator left. */
    public function isLastAdmin(): bool
    {
        return $this->isAdmin()
            && $this->isActive()
            && static::active()->where('role', Role::Admin)->count() <= 1;
    }
}
