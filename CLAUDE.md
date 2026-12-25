# CLAUDE.md

Tadbir RH, HR software for Moroccan SMEs (SaaS; named "Gestion des Congés" until 2026-12-24): Laravel 12 + Inertia + React/TypeScript.
The name is `APP_NAME` only (`config('app.name')`, `useAppName()` in the frontend): never write it in a page.
UI and PDFs in French; code, comments and commits in English.

## Checks (same as CI)

```
php artisan test --compact
vendor/bin/pint --test
composer analyse
npm run format:check
npm run lint:check
npm run types
npm run build
```

- Tests use in-memory SQLite (phpunit.xml); local app uses MySQL.
- Run only the affected test files while working, the full suite once at the end;
  filter output to the summary (`| grep -E "^\s+FAILED|Tests:"`).
- `public/build/` is committed: rebuild after frontend changes.
- `composer analyse` = Larastan level 5 (`phpstan.neon`), kept at zero without a baseline: fix the cause, no `@phpstan-ignore`. Every relation says
  what it returns (`@return BelongsTo<User, $this>`); a `Builder` or `Collection` parameter too (`Builder<Company>`). Use `self::query()` when the return type names the model.
- `security.yml` (also every Monday): `composer audit`, `npm audit`, Gitleaks on the whole git history (`.gitleaks.toml` allows only the `.env.e2e` key).

## Multi-company (ROADMAP.md §8)

One database, a `company_id` on every company-owned table, filtered automatically.
Status: Phases A and B (8.1–8.22), 8.23 (subdomains), 8.24 (public site), 8.25 (sign-up) and
8.26 (welcome checklist, `App\Services\SetupChecklist`) and 8.27 (Abonnement page,
`App\Services\Subscription`), 8.28 (platform admins), 8.29 (companies list), 8.30 (company
detail, suspend), 8.31 (platform dashboard, `App\Services\PlatformStats`) and 8.32 (support
access) done — Phase D complete; Phase E complete: 8.33 (invoices), 8.34 (invoice PDF + list), 8.35 (paid / unpaid read-only), 8.36 (account
closure). Phase F complete: 8.37 (demo platform, `DemoPlatformSeeder`), 8.38 (multi-company e2e), 8.39 (docs:
README, DEPLOY.md, Admin guide in `pages/Help.tsx`, platform `Platform/Help` at `admin.{domain}/aide`).
8.40 (one address, below) done. Roadmap §8 is finished; keep README/DEPLOY/both Aide pages in step when billing or platform rules change.
- E2E (8.38): `E2eSeeder` adds company B (`entreprise-b`) and a platform admin; `.env.e2e` uses the
  database cache (one-time links) and `MAIL_LOG_CHANNEL=mail` → `storage/logs/e2e-mail.log`, read by
  `tests/e2e/multi-company.ts` `mailedLink()`; specs `signup`, `isolation`, `platform`.
- Invoices (8.33): `App\Services\InvoiceGenerator`, run daily by `invoices:generate` (`--date=` to
  catch up/test; suspended companies skipped); idempotent (unique company+kind+period_start). Monthly =
  accounts open at any point in the month × price; yearly = accounts open on day 1 × price × 12, then an
  `adjustment` per year-month that ends with more accounts than paid for (× months left). Numbers
  `FA-YYYY-NNNNN` across the platform; `Company::invoices()` lifts the company filter.
- Invoice PDF (8.34): `Invoice::pdf()` (`pdf.invoice`), issuer from `config('billing.issuer')`, customer
  details snapshotted in `invoices.customer` when issued. Listed on Abonnement (Admin downloads
  `admin/abonnement/factures/{invoice}`) and on the platform's company page.
- Payments (8.35): the platform records them (`paid_on`, `payment_method`, reference; can be cancelled).
  `Company::overdueInvoice()` = unpaid `billing.read_only_after_days` (15) after due → `EnforceUnpaidReadOnly`
  (web group, last) refuses non-GET except sign-in/out, password, language, privacy notice, support
  access, revoking an API key; shared prop `unpaid` drives the banner. Computed per request, nothing to reset when paid.
- Closing (8.36): `App\Services\CompanyData` finds company tables from the schema (any table with
  `company_id`): ZIP export (CSV per table, encrypted casts decrypted, minus password/token/secret
  columns, + `companies/{id}/` files; refused during a support visit) and deletion. Admin closes on Abonnement (password) → `deletion_on` = +`billing.closure_days` (30),
  cancellable; `companies:delete-closed` (daily) deletes all rows except `invoices`, sessions,
  notifications, reset/invitation tokens and files, then status `closed`, slug `ferme-{id}` (404).
  Invoice/reminder commands only take `status = active`; platform stats and list hide closed.
- Support access (8.32): the company Admin allows it until `companies.support_access_until`
  (Protection des données page). The platform's one-time link (`SupportAccessController::link`,
  cache) signs in as the company's first active Admin with `SupportSession` in the session;
  `EnforceSupportSession` makes it read-only (non-GET refused), ends it after 1 h / on withdrawal,
  and every step goes to `PersonalDataAccess` (`support_*` actions; data viewed meanwhile is tagged
  "Par le support : name"). A support visit doesn't touch `last_login_at` / `last_active_at`.
- Platform dashboard numbers come from the same counts as the companies list (a test checks they
  match): active employees = accounts not deactivated; revenue = active companies only;
  "à risque" = active and `PlatformStats::whereInactive()` (list filter `?activity=inactive`).
- Public demo (9.5): company with `status` = `demo` at `demo.{domain}` (`CompanyHost::DEMO`, reserved for
  sign-up), built and rebuilt nightly by `demo:refresh` (`DemoSeeder::$companyId`/`$domain`, accounts
  `@demo-atlas.test`). `EnforceDemoReadOnly` refuses non-GET for everyone; `DemoController` signs in at
  `/essayer/{profile}`; a `MessageSending` listener drops mail to demo accounts. Commands that take
  `status = active` skip it; platform counts and list leave it out.
- Suspended company (`status` = suspended, `suspended_at`): `EnsureCompanyNotSuspended` (web group,
  after HandleInertiaRequests) shows `CompanySuspended` (403) on its whole space except logout/logo;
  `reminders:send` skips it. Usage counts: `App\Services\CompanyUsage`; `users.last_login_at` is set
  by a `Login` listener (AppServiceProvider).
- `companies.last_active_at`: set by `ResolveCompanyFromHost` when a signed-in user uses the
  space, at most every 15 min (`Company::recordActivity()`). `Company::users()` lifts the company
  filter (for platform pages, which have no current company).
- Platform administration (8.28): `admin.{domain}` (`CompanyHost::adminHost()`), routes in
  `routes/platform.php` (named `platform.*`, required first in web.php), `platform_admins` table,
  `platform` guard. Protect pages with `AuthenticatePlatformAdmin`, not `auth:platform` (that
  switches the default guard, so `$request->user()` would be a PlatformAdmin in company
  middleware). Create one with `php artisan platform:admin`. French only. Counts, never a
  company's personal data.
- Attestation check: `attestations.verification_code` (random, set when issued) is in the PDF's QR code (`App\Support\QrCode`) and
  opens `/verifier/{code}` (`AttestationVerificationController`), public, on the company's subdomain, also while it is suspended.
  It shows initials only: never add personal data there. Status `revoquee` = revoked by HR (final, no more PDF).
- Arrivals/departures (7.1): checklists copy the company template (`ChecklistTemplateItem::forKind()` seeds the defaults on first use);
  `FinalSettlement` computes the solde de tout compte (`config/offboarding.php`); `departures:close` deactivates after the last day.
- Training (7.2): `Training` (yearly plan) → `TrainingSession` → `TrainingParticipant`; `reviews.training_id` links a need from an annual
  review; levels in `EmployeeSkill::assess()`. OFPPT refunds are tracked, never computed (rates not confirmed).
- Expenses (7.3): who may act is on `ExpenseReport` (`canBe…By`). `PayrollRunController::generate()` puts approved reports in
  `inputs['reimbursements']` and sets `payslip_id`; they stay out of gross, contributions, tax and cost.
- Disciplinary (7.5): `DisciplinaryCase`, state derived from its dates; Admin/RH only, RH for plain employees only (`canBeHandledBy()`, `scopeVisibleTo()`); never show it to the
  employee, manager or Paie. A decided suspension is unpaid: `suspendedDates()` → `unpaid_from_hr` in `PayslipCalculator`. No hard edit after `notified_on`, only `closed_on` (cancelled).
- Equipment (7.6): an `EquipmentAssignment` with no `returned_on` = still out. `ChecklistTask.tied_to = 'equipment'` blocks and auto-ticks the departure task.
- Occupational health (7.7): due visits are computed by `OccupationalHealth` (never stored); fitness result only, no diagnosis. Deadlines in `config/occupational-health.php`, unverified against loi 18-12 itself.
  Files of 7.5–7.7 go through `HasHrFiles` / `HrFileController`; deadlines shown to HR come from `HrTodo::administration()`.
- Benefits (7.8) and loans (7.9): a payslip keeps its own copy in `inputs['benefits']` / `inputs['loans']`; figures in `benefit_lines`, `loan_lines` (`advances` = typed + registered).
  Plans' employee share lowers `taxable` when `deductible`; `employer_total` includes them, `employer_benefits` is their part (leave it out of anything about the CNSS).
  A loan's balance is computed from `LoanPayment` (`Loan::balance()`), written only when a month is locked (`LoanSchedule::record()`) or typed by HR; never deduct outside `LoanSchedule`. Loans: `Loan::MAX_SHARE` of the net (art. 386), advances are not capped.
- Shift planning (7.10): `App\Services\WorkPlanning::dayOf($user, $day)` (→ `PlannedDay`) is the only answer to "does this person work that day, and when": a `ShiftChange` for that
  day, else the period (`WorkPeriod`) of their team that started last, else the one for people without a team, else the company's hours. Never read `work_start` or `isWeekday()` for a
  person; leave days: `LeaveCalculator::forUser()`; in the frontend `useLeaveRulesOf()`. A period keeps dated `versions` of its cycle: after editing a shift or a cycle, `applyFrom($date)`, never rewrite the
  past. A night belongs to the day it starts (minutes over 1440 in `ShiftTimes`). Planned work on a public holiday → `inputs['holiday_hours']` × `holiday_work_rate`; an `extra` day is overtime.
- Sign-in security (T2): `App\Support\SecurityPolicy::for($companyId)` = the company's rules (`companies.security_settings`, page `admin/securite`, Admin only). `Password::defaults()` reads them: use it
  for every password field, never `min:8`. `LoginLock` locks by account, not IP. 2FA: `App\Services\TwoFactor` + `App\Support\Totp`; after the password the person stays a guest until
  `two-factor-challenge`. `EnforceAccountSecurity` sends expired passwords and missing required 2FA to where they are fixed (not support visits, not the demo). Never show a user's secret or
  codes to a support visit; `two_factor_*` stay in `User::$hidden`. Platform admins have no 2FA yet.
- Law 09-08 (T4): retention periods only from `RetentionRules::all()`, never the config. A new table about people goes in `PersonalDataExport::data()`, `DataRetention::anonymize()` (then `ANONYMIZED_VERSION` + 1)
  and `PersonalDataCoverageTest`, which fails until it does; retention deletes only when the Admin confirms, never in a migration. Notice text: `PrivacyNotices::content()`, French, + 1 to `TEXT_VERSION` for a change of
  substance (everyone accepts again: `User::hasAcceptedNotice()`, `scopeNoticeNotAccepted()`, never `privacy_acknowledged_at` alone). Register: `ProcessingActivity::register()`, new entries in `defaults()`. No text found sets retention periods: don't cite one.
- Document folder (T5): the `employee_documents` row is always the current file, so alerts and lists read only that; a newer file goes through `EmployeeDocument::replaceFile()`, which keeps the old one in `EmployeeDocumentVersion`
  (HR and Paie only, plus the employee's export). Delete through the models, never in bulk, or the files stay on the disk. `search` is filled on save (`searchable()`: no accents). Periods by type: `RetentionRules::documents()`, only shorter than the folder's.
- Excel import (T10): `EmployeeImport::check()` is the dry run and the only place that decides a row's `outcome` (create, update, unchanged, rejected); `import()` saves exactly that. A new check goes in `check()`
  as a `problem(column, …)`, never in `import()`. An unchanged row writes nothing (no access log entry): compare values with `same()`, not `isDirty()` (encrypted fields always look dirty with
  `APP_PREVIOUS_KEYS`). History: `EmployeeImportRun` (counts only); rejects files are personal data, deleted by `imports:prune`.
- API (T7, `routes/api.php`, `Api\*Controller`): read-only. The contract is `resources/openapi/v1.json` (hand-written, OpenAPI 3.0 for Postman and Swagger), which also draws `/documentation-api`;
  `ApiDocumentationTest` compares it with routes, parameters and real answers: change both together, only add fields (a rename or removal is `/v2`). `AuthenticateApiKey` finds the company from the key and runs in it, with nobody signed in
  and no session; a new address also needs `api.permission:x` and a name `api.<kind of data>…` (what `ApiUsage` counts, and logs as `api_read` once per key, kind and day). Why someone is away only when `tellsReasons()`, else null. Never give CIN,
  CNSS, RIB, pay, address, comments or files. An `ApiKey` is never deleted nor its permissions changed: the row says who received the data (notice, register, data export). Errors: `ApiProblem`. Tests: `CallsApi`.
- Access log (T3): `PersonalDataAccess::record()` is the only way to write it; `App\Services\AuditChain` numbers and chains entries per company (HMAC, key from `APP_KEY`),
  `audit_chains` holds each log's end. Never update or delete an entry (retention included), and never change what `AuditChain::hash()` / `seal()` cover: every existing log would look broken.
  `audit:verify` nightly; page and Excel (`AuditLogWorkbook`) for the Admin. `demande_events` is not chained (anonymization erases its contents).
- Payroll rates by year: `PayrollRates::get($key, $year)` / `forYear()` for the current company, `legal($year)` without one; never `config('payroll…')` for a rate.
  A new law = an entry in `config/payroll.php` `years` (only what changes, source in a comment). `companies.payroll_settings` = the company's own changes by year (`PayrollRates::store()`).
- Tax return (7.4): figures only from locked payslips (`AnnualTaxReturn`); `tax_returns` holds codes, payments, filing. `TaxReturnXml` follows
  the DGI spec v2.0 (2015), unverified against the current one: say so wherever it is offered.
A change of billing cycle waits for the next renewal (`next_billing_cycle`/`_on`) and is applied
by `Subscription::applyDueChange()`.
Prices live in `config/billing.php`.

- Sign-up (`App\Services\CompanySignUp`): company + settings row + first Admin, then a one-time
  `/bienvenue/{token}` link (cache) signs the Admin in on the new subdomain. Reserved subdomains:
  `CompanyHost::RESERVED`.
- `User` implements `MustVerifyEmail`, but only the sign-up Admin starts unverified: `User::booted()`
  marks every other new account verified unless `email_verified_at` is set explicitly (to null).

- `App\Support\CurrentCompany`: the company being worked on. Order: `set()`/`run()`
  (web requests: the subdomain, `ResolveCompanyFromHost`), then the logged-in user's company. Commands and jobs must `run()` per company
  (see `SendReminders`). With none, company-owned queries throw `NoCurrentCompany`.
  In app code use `run()`, never `set()`: `set()` outlives the request in queue
  workers (and across requests in a test), `run()` always puts the previous one back.
- `App\Models\Concerns\BelongsToCompany`: global scope + fills `company_id` on create.
  Validation: use `Model::existsInCompany()` / `Model::uniqueInCompany('col')`, never
  plain `exists:table` / `unique:table` (they read the table directly, across companies).
- Opt out of the filter only on purpose: `withoutGlobalScope(CompanyScope::class)`.
  Bulk `insert()` also applies scopes: use `withoutGlobalScopes()->insert()`.
- E-mail is unique across the platform; other identifiers (matricule, CIN, names,
  numbers, months) are unique per company.
- Subdomains (`App\Support\CompanyHost`): each company on `{slug}.{app.domain}`
  (locally `{slug}.localhost:8000`), guests included; unknown slug → 404. Sign-in
  (`App\Auth\CompanyUserProvider`) only finds the subdomain's users. The bare domain has
  no company: only `ResolveCompanyFromHost::PLATFORM_ROUTES`; its `/login` asks for the
  space's address. `route()`/`url()` put the current company's subdomain in links
  (also in commands and queued e-mails).
- One address (8.40, `CompanyHost::single()`; on by itself on `*.laravel.cloud`, or `APP_SINGLE_ADDRESS=true`): no subdomains, the
  signed-in user's company is the current one. `ResolveCompanyFromHost::singleAddress()` decides: public site (`SITE_ROUTES`,
  nobody signed in: `CurrentCompany::outside()`), then the company named by a link (`namedByLink()`), then the account's.
  A new route open to guests must be placed there. Platform at `/plateforme`, same session, other guard. Build URLs with
  `CompanyHost::url()` / `publicPath()` / `adminUrl()` / `spaceQuery()`, never from the host; frontend texts: `useSingleAddress()`.
  Tests: `SingleAddressTest`; run any other with `APP_SINGLE_ADDRESS=true php artisan test …` (CI runs the suite in both modes);
  a test about subdomains gets `->skip(fn () => CompanyHost::single(), …)`.
- On-premise (T14, `CompanyHost::onPremise()`, `APP_ON_PREMISE=true`): a client's own server, one company (`Company::FIRST`), always one address. `ResolveCompanyFromHost::NOT_ON_PREMISE` = the
  routes that don't exist there: add any new platform, public-site or billing route to it; hide it in the frontend with `useOnPremise()`. Tests: `OnPremise` trait. Package in `deploy/on-premise/`
  (no queue container: queueing something means adding one); run `drill.sh` after changing it (needs Docker, about 5 min). Guide: `docs/installation-sur-site.md`.
- Tests: relative URLs go to the acting user's (or fallback) company's subdomain; for
  guests in isolation tests use `$this->b->url('/path')`.

### Recipe for a Phase B task (one module per task)

1. Migration: add `company_id` nullable (`foreignId()->constrained()`), fill with 1,
   make it required — all in the same migration; turn app-wide unique indexes into
   `(company_id, …)`.
2. `use BelongsToCompany;` on the models; swap `exists:`/`unique:` rules; fix any
   `DB::table` / raw SQL / per-request static cache (key caches by company).
3. `tests/Feature/<Module>IsolationTest.php` with `uses(RefreshDatabase::class, TwoCompanies::class)`:
   B gets 404 on A's pages, files, exports and PDFs (`assertNotFoundFor`); B's lists,
   counts and Excel files show none of A's rows (`assertCannotSee`) — always next to a
   check that A does see them, so the test cannot pass by accident.
4. Run the module's tests, the full suite once, Pint, then `php artisan migrate` locally.

## Windows quirks

- Git Bash drops backslashes in some scripts (`App\Models\X` became `AppModelsX`):
  edit PHP namespaces with the Edit tool or a PHP script, not sed/node one-liners.
- Many files are CRLF: `sed` patterns anchored with `$` silently miss.
- PHP 8.5 prints "deprecated" notices from vendor code in tests; they still pass.
