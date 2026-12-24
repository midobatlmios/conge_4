<?php

namespace App\Http\Middleware;

use App\Http\Controllers\DemoController;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Holiday;
use App\Services\LeaveCalculator;
use App\Services\WorkPlanning;
use App\Support\CompanyHost;
use App\Support\LeaveRules;
use App\Support\SupportSession;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Interface language (fr, ar, en); server messages and PDFs stay in French for now.
            'locale' => \App\Http\Controllers\LocaleController::current($request),
            // One-off messages after an action, shown as toasts (components/app-toaster.tsx).
            'flash' => fn (): array => [
                // Fixed sentences are translated (lang/ar.json, lang/en.json); others stay as written.
                'success' => ($message = $request->session()->get('success')) ? __($message) : null,
                'error' => ($message = $request->session()->get('error')) ? __($message) : null,
            ],
            // The company's name, accent color and logo (or initials), on every page incl. sign-in.
            'brand' => fn (): array => CompanySetting::current()->brand(),
            // Every company on one address (no subdomains): some texts say how to sign in.
            'singleAddress' => CompanyHost::single(),
            // On the client's own server: no subscription nor platform support to show.
            'onPremise' => CompanyHost::onPremise(),
            // Public site contact (9.9): each one hidden until set in config/site.php.
            'siteContact' => ['whatsapp' => config('site.whatsapp'), 'phone' => config('site.phone')],
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role,
                    // Approves their team's requests first (two-step approval).
                    // Approves requests: their team, or one delegated to them today.
                    'is_manager' => $request->user()->approvesRequests(),
                    'can' => $request->user()->permissions(),
                ] : null,
            ],
            // A platform admin's read-only support visit (8.32): shown as a banner.
            'support' => fn (): ?array => SupportSession::active()
                ? ['name' => SupportSession::name(), 'expires_at' => SupportSession::expiresAt()?->toIso8601String()]
                : null,
            // An invoice unpaid too long (8.35): the space is read-only, shown as a banner.
            'unpaid' => function () use ($request): ?array {
                $invoice = $request->user() ? $request->attributes->get(EnforceUnpaidReadOnly::INVOICE) : null;

                return $invoice ? ['number' => $invoice->number, 'amount' => $invoice->amount, 'due_on' => $invoice->due_on->toDateString()] : null;
            },
            // The public demo (9.5): read-only, with a way to switch profile and to sign up (guests too).
            'demo' => function () use ($request): ?array {
                $company = $request->attributes->get(ResolveCompanyFromHost::COMPANY);

                return $company instanceof Company && $company->isDemo()
                    ? ['company' => $company->name, 'profiles' => DemoController::PROFILES, 'signup' => rtrim((string) config('app.url'), '/').'/creer-mon-espace']
                    : null;
            },
            // The account is being closed (8.36): everyone sees when the data goes.
            'closing' => function () use ($request): ?array {
                $company = $request->user() ? $request->attributes->get(ResolveCompanyFromHost::COMPANY) : null;

                return $company instanceof Company && $company->isClosing() ? ['deletion_on' => $company->deletion_on->toDateString()] : null;
            },
            // Signed in to the platform administration (admin.{domain}, 8.28).
            'platformAdmin' => fn (): ?array => $request->routeIs('platform.*')
                ? $request->user('platform')?->only(['id', 'name', 'email'])
                : null,
            'ziggy' => fn (): array => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            // Sites for the employee forms (HR only; empty list: the field is hidden).
            'sites' => fn (): array => $request->user()?->isHr() ? \App\Models\Site::orderBy('name')->get(['id', 'name'])->all() : [],
            'leaveRules' => fn (): array => [
                'maxDaysPerYear' => LeaveRules::get('max_days_per_year'),
                'countedTypes' => LeaveRules::get('counted_types'),
                'fixedDeductions' => LeaveRules::get('fixed_deductions'),
                'seniorityBonusDays' => LeaveRules::get('seniority_bonus_days'),
                'seniorityYears' => LeaveRules::get('seniority_years'),
                // The signed-in user's balance for the current year (days earned so far, used, left).
                'balance' => $request->user() ? app(LeaveCalculator::class)->balance($request->user()) : null,
                'typeLimits' => LeaveRules::get('type_limits'),
                'halfDayTypes' => LeaveRules::get('half_day_types'),
                // Supporting documents: types that need one before HR accepts, accepted files, size limit.
                'documentTypes' => LeaveRules::get('document_types'),
                // Sick leave can be declared up to this many days after it started.
                'sickLeaveBackdateDays' => LeaveRules::get('sick_leave_backdate_days'),
                'documentMimes' => config('conge.document_mimes'),
                'documentMaxKb' => config('conge.document_max_kb'),
                'workingDays' => LeaveRules::get('working_days'),
                // Only signed-in pages count leave days; skip the query for guests.
                // The signed-in person's site: national holidays plus its local ones.
                'holidays' => $request->user() ? Holiday::keys($request->user()->site_id) : [],
                // Their own working days (7.10); null: the usual week above.
                'planning' => $request->user() ? app(WorkPlanning::class)->calendarOf($request->user()) : null,
            ],
            // Whether the company plans shifts (7.10): the menu then has « Planning ».
            'plansShifts' => fn (): bool => $request->user() && app(WorkPlanning::class)->used(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
