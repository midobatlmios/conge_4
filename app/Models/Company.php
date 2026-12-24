<?php

namespace App\Models;

use App\Models\Scopes\CompanyScope;
use App\Support\CompanyHost;
use App\Support\LeaveRules;
use App\Support\PayrollRates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A company using the platform, reached on its own subdomain (slug). Company
 * #1 is the one the app served before it became multi-company.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $status
 * @property string $billing_cycle
 * @property \Illuminate\Support\Carbon|null $billing_year_starts_on
 * @property string|null $next_billing_cycle
 * @property \Illuminate\Support\Carbon|null $next_billing_cycle_on
 * @property \Illuminate\Support\Carbon|null $terms_accepted_at
 * @property \Illuminate\Support\Carbon|null $setup_dismissed_at
 * @property \Illuminate\Support\Carbon|null $last_active_at
 * @property \Illuminate\Support\Carbon|null $suspended_at
 * @property \Illuminate\Support\Carbon|null $support_access_until
 * @property \Illuminate\Support\Carbon|null $closure_requested_at
 * @property string|null $closure_requested_by
 * @property \Illuminate\Support\Carbon|null $deletion_on
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property array<string, mixed>|null $retention_settings
 * @property array<string, mixed>|null $cndp_steps
 * @property int $privacy_notice_required
 * @property int $privacy_text_version
 * @property int|null $active_employees_count only when counted (withCount)
 */
class Company extends Model
{
    /** The company that owned all the data before multi-company. */
    public const FIRST = 1;

    public const ACTIVE = 'active';

    /** Suspended by the platform (8.30). */
    public const SUSPENDED = 'suspended';

    /** Closed by its Administrateur (8.36), its data deleted; the row stays for the platform's invoices. */
    public const CLOSED = 'closed';

    /**
     * The public demo (9.5) at demo.{domain}: read-only for everyone, rebuilt
     * every night by demo:refresh. Never invoiced, reminded or counted: those
     * only take active companies, and the platform's counts leave it out.
     */
    public const DEMO = 'demo';

    /** last_active_at is updated at most this often. */
    public const ACTIVITY_EVERY_MINUTES = 15;

    /** Billing cycles (8.25): paid each month, or the whole year at once at a lower price. */
    public const MONTHLY = 'monthly';

    public const YEARLY = 'yearly';

    protected $fillable = [
        'name', 'slug', 'status', 'billing_cycle', 'billing_year_starts_on', 'next_billing_cycle', 'next_billing_cycle_on',
        'terms_accepted_at', 'setup_dismissed_at', 'leave_settings', 'payroll_settings',
    ];

    /** @var array<string, string> */
    protected $casts = [
        // Yearly companies: the day their paid year starts (App\Services\Subscription).
        'billing_year_starts_on' => 'date',
        // A change of billing cycle waiting for the next renewal.
        'next_billing_cycle_on' => 'date',
        'terms_accepted_at' => 'datetime',
        // The welcome checklist was hidden (SetupChecklist).
        'setup_dismissed_at' => 'datetime',
        // Suspended by the platform since (8.30).
        'suspended_at' => 'datetime',
        // The platform's support may look at the space until then (8.32).
        'support_access_until' => 'datetime',
        // Closing the account (8.36): asked then, data deleted on deletion_on, done at closed_at.
        'closure_requested_at' => 'datetime',
        'deletion_on' => 'date',
        'closed_at' => 'datetime',
        // Someone of the company last used its space (8.29).
        'last_active_at' => 'datetime',
        // Only the leave rules this company changed (App\Support\LeaveRules).
        'leave_settings' => 'array',
        // Only the payroll rates this company changed, by the year they apply from (App\Support\PayrollRates).
        'payroll_settings' => 'array',
        // Only the sign-in rules this company changed (App\Support\SecurityPolicy).
        'security_settings' => 'array',
        // Only the retention periods this company changed (App\Support\RetentionRules).
        'retention_settings' => 'array',
        // CNDP steps done (« Protection des données »): their dates, where data is hosted.
        'cndp_steps' => 'array',
        // Version of the notice everyone must have accepted (App\Services\PrivacyNotices).
        'privacy_notice_required' => 'integer',
        'privacy_text_version' => 'integer',
    ];

    protected static function booted(): void
    {
        // A new company starts with Morocco's national holidays.
        static::created(fn (self $company) => Holiday::seedNational($company));
        static::saved(function () {
            app(LeaveRules::class)->flush();
            app(PayrollRates::class)->flush();
            app(CompanyHost::class)->flush();
        });
    }

    /** Where the company says its data is kept: a key of PrivacyNotices::HOSTING, null until it says. */
    public function hosting(): ?string
    {
        return $this->cndp_steps['hosting'] ?? null;
    }

    /**
     * All its accounts, also read from outside the company (the platform
     * administration, which has none set): the company filter is lifted here,
     * the foreign key does the filtering.
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class)->withoutGlobalScope(CompanyScope::class);
    }

    /**
     * The platform's invoices to it (8.33), also read from the platform
     * administration: as users(), the foreign key does the filtering.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->withoutGlobalScope(CompanyScope::class);
    }

    /**
     * Its oldest invoice still unpaid billing.read_only_after_days after its due
     * date (8.35): while there is one, the space is read-only
     * (EnforceUnpaidReadOnly, which looks it up once per request).
     */
    public function overdueInvoice(): ?Invoice
    {
        // On the client's own server there is no subscription.
        if (CompanyHost::onPremise()) {
            return null;
        }

        return $this->invoices()->whereNull('paid_on')
            ->whereDate('due_on', '<=', today()->subDays((int) config('billing.read_only_after_days')))
            ->orderBy('due_on')->first();
    }

    /**
     * Someone of the company is using its space: note when, at most every
     * ACTIVITY_EVERY_MINUTES (one small update, no model events).
     */
    public function recordActivity(): void
    {
        if ($this->last_active_at === null || $this->last_active_at->lt(now()->subMinutes(self::ACTIVITY_EVERY_MINUTES))) {
            $this->last_active_at = now();
            static::query()->whereKey($this->id)->update(['last_active_at' => $this->last_active_at]);
        }
    }

    public function isDemo(): bool
    {
        return $this->status === self::DEMO;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::SUSPENDED;
    }

    /** By the platform (8.30): its space shows "compte suspendu" until reactivated. */
    public function suspend(): void
    {
        $this->forceFill(['status' => self::SUSPENDED, 'suspended_at' => now()])->save();
    }

    public function reactivate(): void
    {
        $this->forceFill(['status' => self::ACTIVE, 'suspended_at' => null])->save();
    }

    /** Its Administrateur asked to close the account (8.36): the data goes on deletion_on, unless cancelled. */
    public function isClosing(): bool
    {
        return $this->deletion_on !== null && $this->closed_at === null;
    }

    public function requestClosure(User $by): void
    {
        $this->forceFill([
            'closure_requested_at' => now(),
            'closure_requested_by' => $by->name,
            'deletion_on' => today()->addDays((int) config('billing.closure_days')),
        ])->save();
    }

    public function cancelClosure(): void
    {
        $this->forceFill(['closure_requested_at' => null, 'closure_requested_by' => null, 'deletion_on' => null])->save();
    }

    /** The Administrateur lets the platform's support look at the space, read-only (8.32). */
    public function allowsSupportAccess(): bool
    {
        return ! $this->isSuspended() && $this->support_access_until !== null && $this->support_access_until->isFuture();
    }

    /** @return HasOne<CompanySetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }
}
