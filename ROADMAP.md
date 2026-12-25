# Roadmap — taking Tadbir RH to the next level

Ordered by impact. Each item says **why it matters** and roughly **how big** it is
(S = a few hours, M = 1–2 days, L = several days).

Already done: leave rules (working days, holidays, annual allowance, overlaps),
French UI, closed registration, admin safeguards, code structure (enums, service,
policy, form requests), check-only CI.

---

## 1. Must-have before real use

| # | Item | Why | Size |
|---|------|-----|------|
| 1.1 | **Real email sending** (SMTP / Mailgun / Brevo) | "Mot de passe oublié" can't send its link today; employees should also get an email when a request is accepted/refused | S |
| 1.2 | **Deactivate employees** (instead of deleting) | People leave; their leave history must stay for payroll and audits | S |
| 1.3 | **Holidays managed in the admin UI** (DB table instead of `config/conge.php`) | Eid / Mawlid dates change every year; HR must add them without a developer | M |
| 1.4 | **Audit history** on each request (who created, edited, accepted/refused, when) | Disputes and labour inspections need a trace | M |
| 1.5 | **Production hosting**: PHP 8.3/8.4, HTTPS, daily DB backups, error monitoring (Sentry) | This machine runs PHP 8.5, which the dependencies don't support; no backups = data loss risk | M |

## 2. HR features that make it a real product

| # | Item | Why | Size |
|---|------|-----|------|
| 2.1 | **Employee records**: matricule, department, job title, hire date, manager | Everything below depends on it | M |
| 2.2 | **Monthly accrual**: 1.5 days per month worked (Moroccan labour code) + seniority bonus (+1.5 days per 5 years) | A flat 18 days is wrong for new hires and long-serving staff | M |
| 2.3 | **Carry-over** of unused days to next year (with a cap / expiry date) | Common HR rule; avoids losing days on 1 January | S |
| 2.4 | **Two-step approval**: manager first, then HR | One admin approving everything doesn't scale past a small team | L |
| 2.5 | **Team calendar** (month view: who is off when) | Managers avoid half the team leaving at once; most-requested feature in leave apps | M |
| 2.6 | **Cancel an accepted leave** (cancellation request → admin approves → days returned) | Plans change; today an accepted request is stuck | S |
| 2.7 | **Half days** (morning / afternoon) | Very common need | M |
| 2.8 | **Supporting documents** (marriage / death / birth certificate upload) | Required for exceptional leave | S |
| 2.9 | **Payroll export** (Excel / PDF per month: unpaid days per employee) | HR uses it every month for salaries | S |
| 2.10 | **Admin dashboard**: who's off today, pending count, days used per department | Gives HR an overview at a glance | M |

## 3. Code quality & reliability

| # | Item | Why | Size |
|---|------|-----|------|
| 3.1 | **Frontend forms → Inertia `useForm`** (replace axios + manual state) | Less code, consistent errors and loading states everywhere | M |
| 3.2 | **End-to-end tests** (Playwright or Laravel Dusk): login → submit → approve → notified | Catches bugs like the broken password reset automatically | M |
| 3.3 | ✅ **Static analysis** (Larastan level 5+) in CI — done: level 5, no baseline (`composer analyse`); with it, a security workflow on each push and every Monday (`composer audit`, `npm audit`, Gitleaks on the git history) | Finds type bugs before they reach users | S |
| 3.4 | **Frontend unit tests** (Vitest) for `resources/js/lib/leave.ts` | Keeps the browser day-count in sync with the server | S |
| 3.5 | **Single source for leave rules**: frontend reads everything from the server (no duplicated logic) | Avoids the two copies drifting apart | S |
| 3.6 | **Git workflow**: branches + pull requests + meaningful commit messages + CHANGELOG | Reviewable history; looks professional to employers | S |

## 4. Polish & experience

| # | Item | Why | Size |
|---|------|-----|------|
| 4.1 | ✅ **Toast notifications** for success/error instead of inline banners + page reloads (done: server messages shown as toasts on every page, errors of actions too) | Feels like a modern app | S |
| 4.2 | ✅ **Confirm dialogs** using the app's own modal instead of `window.confirm` (done: every confirm and prompt, incl. refusal reasons and the CNSS date) | Consistent look, works in French | S |
| 4.3 | ✅ **Loading skeletons** and empty-state illustrations (done: empty states with a next step on the main lists; placeholders while notifications and history load) | Feels faster and friendlier | S |
| 4.4 | ✅ **Accessibility pass** (keyboard navigation, labels, contrast) (done: WCAG 2.1 AA checked with axe-core in the E2E tests, light and dark mode; skip link, current page in the menu, focus rings) | Required in many companies; better for everyone | S |
| 4.5 | **Progressive Web App** (installable on phone) | Employees check balance from their phone | M |
| 4.6 | ✅ **Arabic / English languages** (i18n) — done in 3 phases: language saved per user (header switch, sign-in pages), Arabic right-to-left; all employee and HR pages (~1 070 texts); server messages (validation, sign-in, success/error notices, password e-mails in the recipient’s language) and the in-app notifications. Stay French on purpose: PDFs and exports, the legal privacy notice, the public careers page. Arabic to be proofread by a native speaker | Useful in Morocco for multilingual teams | M |

## 5. Portfolio / presentation

| # | Item | Why | Size |
|---|------|-----|------|
| 5.1 | **Screenshots + demo GIF in README** | First thing a recruiter sees | S |
| 5.2 | **Public demo** (seeded with fake data, reset nightly) | Lets people try it without installing | M |
| 5.3 | **Architecture section** in README (diagram of request → policy → form request → service) | Shows you understand the design | S |
| 5.4 | ✅ **HR user guide** — done: in-app « Aide » page by role (employee, manager, RH, Paie), with links to each screen, printable | Real users need it; shows product thinking | S |

## 6. From leave manager to HR application (SIRH)

What turns a leave module into a tool HR runs the company with: the whole
employee lifecycle, documents, every kind of absence, reporting and compliance.

### Everyday HR work

| # | Item | Why | Size |
|---|------|-----|------|
| 6.1 | ✅ **Sick leave (congé maladie)** (done: declared within 48 h, no manager step, certificate required, CNSS dossier tracking, sick days in payroll): own type and counter, medical certificate required, CNSS declaration reminder | The most frequent absence; no HR tool is credible without it | M |
| 6.2 | ✅ **Administrative documents on request** (done: employee asks, RH issues a numbered PDF; company page "Entreprise"; salary on contracts; QR code on the PDF to a public page saying genuine / revoked, revocation by RH): "Attestation de travail" / "Attestation de salaire" generated as PDF with the company letterhead and the employee record | One of HR's most frequent requests in Moroccan companies; instant visible value | M |
| 6.3 | ✅ **Contracts** (done: history per employee, legal trial period suggested from the category, alerts on the employee page and Vue d'ensemble): type (CDI, CDD, stage, ANAPEC), start/end dates, trial period, alerts ("CDD de X se termine dans 30 jours", "fin de période d'essai") | HR tracks contracts before anything else | M |

### Complete employee record

| # | Item | Why | Size |
|---|------|-----|------|
| 6.4 | ✅ **Personal & administrative data**: CIN, CNSS number, birth date, address, RIB, emergency contact (HR-only access) — done: employee page `/admin/users/{id}`, encrypted fields, RIB key check, employee reads own data in Paramètres | Needed for payroll, declarations and attestations | M |
| 6.5 | ✅ **Employee document folder**: contract, CIN copy, diplomas (private storage, as for leave certificates) — done: categories, optional expiry date with 30-day alert (employee page + Vue d'ensemble), employee reads own in Paramètres → Mes documents | Replaces the paper file in the HR cabinet | S |
| 6.6 | ✅ **Org chart** built from the manager links (done: "Organigramme" page for everyone, search, collapsible teams, outline on phones) | Shows the structure at a glance; already have the data | S |
| 6.7 | ✅ **Import employees from Excel** (with a downloadable template and error report) — done: check before import (all or nothing), updates existing employees, invitation e-mails | No company re-types 50 people by hand | M |
| 6.17 | ✅ **Career history** (promotions, raises, transfers) — done: « Évolution de carrière » on the employee page, applied at once to the record and the current contract with before → after values, only the latest can be undone, employee sees « Mon évolution » in Paramètres, included in the data export | Promotions and raises are part of the employee file; payroll cost needs past salaries | S |

### Steering and day-to-day running

| # | Item | Why | Size |
|---|------|-----|------|
| 6.8 | ✅ **HR indicators** (done: "Indicateurs RH" page per year and department, year-end report in Excel): absence rate, headcount over time, turnover, days expiring soon, year-end report | What HR presents to management | M |
| 6.9 | ✅ **Reminders** (done: managers about requests waiting 3 working days, HR daily summary, data-protection notice; `reminders:send` scheduled weekdays 08:00): requests waiting > 3 days nudge the manager/HR; carried-over days expiring on 31 March trigger an alert in February | Nothing gets stuck or lost | S |
| 6.10 | ✅ **Delegation**: a manager on leave hands their approvals to someone else (done: set by the manager on « Mon équipe » or by HR, chosen dates, both can decide, notifications and reminders go to the delegate) | Approvals don't stop during holidays | S |
| 6.11 | ✅ **Calendar export** (iCal feed of approved leave for Outlook / Google Calendar) — done: « Mes congés » and « Absences de mon équipe » (names only) via private links in Paramètres → Calendrier | Leave shows up where people already plan | S |
| 6.22 | ✅ **Recruitment (ATS)** — done: offers (draft → published → closed) on a public careers page `/carrieres` with an application form (CV upload, data-protection consent, anti-robot field, rate limit); HR adds candidates by hand too; 6-stage board per offer; interviews scheduled by HR and evaluated by the interviewer / hiring manager (4-level scale); hiring creates the account, record, contract, files the CV and sends the invitation; figures (open offers, applications, time to hire); applications not hired deleted after 2 years with the retention tools | Last core HR module: from job ad to first day | M |
| 6.21 | ✅ **Performance (entretiens annuels)** — done: yearly campaign opened by RH (one review per active employee), self-evaluation → manager evaluation (rates last year’s objectives, feedback, strengths, progress areas, training needs, sets 3–5 weighted objectives for next year) → employee comment → RH closes; 4-level scale; manager’s promotion / raise recommendation (hidden from the employee) that RH applies as a career change pre-filled in one click; pages « Entretiens annuels » (everyone, translated) and « Campagnes d’entretiens » (HR) | The second pillar of HR after admin: evaluation, objectives, careers | M |
| 6.20 | ✅ **Payroll (bulletins de paie), v1** — done: monthly run prepared by Paie (draft → à valider) and locked by RH/Admin (not the preparer); base prorated to working days employed, legal seniority bonus, overtime from Pointage (adjustable), CNSS/AMO/frais pro/IR 2025 with family deduction, employer contributions; PDF payslip; employees download theirs in Paramètres → Mes bulletins once locked. Rates in `config/payroll.php` (to be checked by an accountant). v2 done: unpaid leave + unjustified absences deducted at salary ÷ 26 a day, bonuses and allowances (taxable or not), advances and loan instalments, no automatic overtime for cadres, payroll journal + CNSS list (Excel). CNSS e-BDS file (B00–B06, 260-char lines) built from the publicly known layout — to verify on Damancom before the first real declaration. Not yet: recurring loan schedules | The core of an HR system; replaces the separate payroll tool | L |
| 6.19 | ✅ **Attendance (pointage)** — done: « Pointer l'arrivée / le départ » button on the employee space (server time), « Mes pointages » month view, corrections asked by the employee and approved by the manager / delegate / RH, HR « Pointage » page (today, month per employee, Excel), one company schedule with a 10-min lateness tolerance and a start date, overtime by Labour Code rate (+25 / +50 / +100 %, information only) also in the payroll export | Attendance is one of the core HR modules; feeds payroll | M |
| 6.18 | ✅ **Dashboard and report gaps** — done: birthdays in the next 30 days on the Vue d'ensemble, payroll cost (masse salariale brute per month and department, average salary) in the indicators and the Excel report, year-end report also as a PDF | What a management HR dashboard is expected to show | S |

### Trust and compliance

| # | Item | Why | Size |
|---|------|-----|------|
| 6.12 | ✅ **Personal data protection (loi 09-08 / CNDP)** (done: notice accepted at first login, access log for the Administrateur, data export, retention periods, register page with the CNDP checklist): consent, retention periods, export of an employee's data on request, access limited by role | A buyer checks this first; personal data is now stored | M |
| 6.13 | ✅ **Finer roles**: HR, super-admin, read-only (payroll / accountant) instead of one admin role — done: roles admin / rh / paie / user | Matches how companies split responsibilities | M |
| 6.14 | ✅ **Company settings and multi-site** — done: company details, logo and color; sites (« Sites » page), employee site, local holidays per site used for that site’s leave, attendance and payroll; site filter on indicators and attendance | One app per company, branded and multi-site | M |

### Presentation

| # | Item | Why | Size |
|---|------|-----|------|
| 6.15 | ✅ **Company branding** on every page and PDF (done: company name, logo or initials badge and accent color in the sidebar, sign-in pages and attestations) | Looks like the company's own tool | S |
| 6.16 | ✅ **Realistic demo data** (done: `php artisan demo:reset`, fictional company Atlas Distribution): ~30 employees, several departments, a year of history | An empty app looks like a prototype | S |

See also 4.5 (installable on phone) and 4.6 (Arabic / English).

---

## 7. Complete SIRH: remaining modules

What a full SIRH still has that this app does not yet. Each item is new;
7.1 to 7.10 are built so far.

### Whole employee lifecycle (do first)

| # | Item | Why | Size |
|---|------|-----|------|
| 7.1 | ✅ (done in 7.1a–c, « Arrivées et départs ») **Onboarding / offboarding**: arrival and departure checklists (tasks per role: IT, HR, manager); departure reason, notice period, final settlement (solde de tout compte: leave not taken, prorated pay, severance), certificat de travail and reçu pour solde de tout compte as PDF; deactivates the account at the end | Closes the employee lifecycle from hire to exit | L |
| 7.1a | ✅ (done: `ChecklistTemplateItem` / `Checklist` / `ChecklistTask`, defaults in `ChecklistKind::defaults()` on first use; owner ticks from the dashboard or the file) Arrival and departure checklists: a template per company (task, owner = RH / manager / employee / a named person such as IT, due N days from the hire date or last day), started from the employee file; owners tick their tasks on the dashboard; HR sees open checklists on « Arrivées et départs » | Only the owner or HR ticks a task; isolation tested | M |
| 7.1b | ✅ (done: `Departure`, `App\Services\FinalSettlement`, figures in `config/offboarding.php`; HR edits each line, locks, may reopen) Departure: reason, notice (suggested from category and seniority), last day; starts the departure checklist; final settlement computed (prorated last month unless already on a locked payslip, leave not taken × salary ÷ 26, notice not worked, art. 53 severance for a dismissal after 6 months) and adjustable by HR, then locked | Each line tested on fixed data; B can't see A's departures | M |
| 7.1c | ✅ (done: `pdf.work-certificate`, `pdf.settlement-receipt`, `departures:close` daily 01:00) PDFs: certificat de travail (art. 72) and reçu pour solde de tout compte (art. 73–76, 60-day mention) once locked; `departures:close` deactivates accounts after their last day and closes the open contract | Command tested; PDFs 404 for company B | S |
| 7.2 | ✅ (done: « Plan de formation », « Compétences », « Formations »; `Training` / `TrainingSession` / `TrainingParticipant` / `Skill` / `EmployeeSkill`; needs linked by `reviews.training_id`; the refund is tracked, never computed: OFPPT rates to check) **Training (formation)**: yearly training plan, sessions, participants, attendance, cost; links to "training needs" from annual reviews; OFPPT / CSF refund tracking (contrats spéciaux de formation); skills matrix per employee | Second most asked module after payroll; feeds performance | M |
| 7.3 | ✅ (done: « Notes de frais », `ExpenseReport` / `ExpenseItem` / `ExpenseCategory`; `inputs.reimbursements` on the payslip, outside gross, contributions, tax and payroll cost; or paid back outside payroll) **Expense reports (notes de frais)**: employee submits with receipt photo → manager → HR approves; categories and ceilings; approved amounts added to the next payslip as a non-taxable reimbursement | Daily need, and plugs straight into payroll | M |
| 7.4 | ✅ (done: « Déclaration annuelle IR », `AnnualTaxReturn`, `TaxReturnXml` from the 2015 specification v2.0: codes and format to verify on Simpl-IR; Excel; yearly summary PDF for HR and the employee) **Yearly tax filing (état 9421 / Simpl-IR)**: annual income-tax return built from locked payslips (XML/EDI export to verify on the DGI portal), plus each employee's yearly income summary | Legal yearly obligation; completes payroll | M |

### HR administration

| # | Item | Why | Size |
|---|------|-----|------|
| 7.5 | ✅ (done: « Dossiers disciplinaires », `DisciplinaryCase`, `config/discipline.php`; hearing required for a suspension and from the 2nd reprimand in 12 months, 8 days to hear, 48 h to deliver, at most 8 days' suspension: art. 37, 38, 62, 63; suspension days unpaid on the payslip; three PDFs) **Disciplinary records**: warning (avertissement), reprimand (blâme), suspension (mise à pied), with the legal steps (convocation, hearing within 8 days, written decision) and PDFs; visible to HR only | Labour Code procedure HR must be able to prove | M |
| 7.6 | ✅ (done: « Matériel », `EquipmentItem` / `EquipmentHandover` / `EquipmentAssignment`; the departure task linked to equipment waits for every item, then ticks itself) **Equipment**: laptops, phones, badges, cars, keys handed out and returned (with a signed handover PDF); checked in the offboarding checklist | Avoids lost assets when people leave | S |
| 7.7 | ✅ (done: « Santé au travail », `MedicalVisit` / `WorkAccident`, `App\Services\OccupationalHealth`, `config/occupational-health.php`; the 48 h are the employee's deadline to tell the employer and the insurer's for a medical certificate, the employer declares within 5 days: loi 18-12 as summed up in an employers' guide, to confirm with the insurer) **Occupational health**: medical check visits (embauche, periodic) with reminders, workplace accidents (accidents du travail) with the 48 h declaration reminder | Legal follow-up, today done on paper | S |

### Pay and benefits

| # | Item | Why | Size |
|---|------|-----|------|
| 7.8 | ✅ (done: « Retraite et mutuelle », `BenefitPlan` / `BenefitMembership`, lines in `PayslipCalculator`; employee's share taken off the taxable income per CGI art. 59-II and IV, read in the 2023 edition; rates typed from the company's own contracts, to check with the accountant) **Benefits**: CIMR pension and health insurance (mutuelle / AMO complémentaire) per employee, rates per company, deductions on payslips | Most companies have them; payroll is wrong without | M |
| 7.9 | ✅ (done: « Prêts et avances », `Loan` / `LoanPayment`, `App\Services\LoanSchedule`; loans limited to a tenth of the net salary, Code du travail art. 386: the article says « salaire échu », so net rather than gross is the careful reading) **Loans and salary advances**: one loan repaid in monthly instalments, deducted automatically until paid off (payroll v2 only has manual advances) | Frequent request; removes manual work each month | S |

### Platform

| # | Item | Why | Size |
|---|------|-----|------|
| 7.10 | ✅ (done: « Planning » and « Horaires et équipes », `WorkShift` / `WorkCycle` / `WorkTeam` / `WorkPeriod` / `ShiftChange`, read through `App\Services\WorkPlanning`; ready-made 2×8, 3×8 and continuous rotations; a change applies from a day on, days before keep their hours; planned work on a public holiday paid once more on top of the salary, Code du travail art. 223–224; legal limits are reminders, never blocking) **Shift planning**: several work schedules and rotating shifts per team; attendance and overtime use the employee's schedule (today one company schedule) | Needed for factories, shops, call centres | L |
| 7.11 | **Electronic signature**: employees sign contracts, attestations, handover and disciplinary PDFs in the app (simple signature + timestamp + audit trail) | Removes printing and scanning | M |
| 7.12 | **Announcements and HR library**: company news, internal rules, policies, with read receipts | Internal communication in one place | S |
| 7.13 | **Integrations**: ✅ REST API with keys (done: « Connexions API », read-only at `/api/v1`: employees, leave requests, absences, balances; `ApiKey`, `resources/openapi/v1.json`, public documentation at `/documentation-api`). Still to do: sign-in with Google / Microsoft (SSO), accounting export of the payroll journal | Fits into the company's other tools | M |
| 7.14 | **Mobile app**: finish the installable app (PWA) with offline pages and push notifications for approvals and clock-in | Employees use HR tools from their phone | M |

## 8. Multi-company SaaS

Turn the app into one platform used by many companies: each company has its
own subdomain, data, settings and dashboard; the platform owner (super-admin)
sees companies, usage and revenue. Personal project: billing is simulated
(invoices marked paid by hand, no payment gateway).

**Decisions:** self sign-up, no trial; **50 DH per active employee per month**,
or **40 DH per employee per month if paid yearly**; one database with a
`company_id` on every company-owned table, filtered automatically; one
subdomain per company (`atlas.example.ma`); the super-admin sees counts, never
employees' personal data; an e-mail address belongs to one company (stays
unique app-wide).

**Rules for every task below (to keep risk low):**
- One task = one small change that leaves the app working, tests green and
  deployable. Never two modules in one task.
- New `company_id` columns are added nullable, filled with company #1, then
  made required — in the same migration, so existing data never breaks.
- Every module task ends with **isolation tests**: a user of company B gets
  404 on company A's pages, files, exports and PDFs, and sees none of its rows
  in lists, counts or Excel files.
- Until phase C, the deployed app keeps working exactly as today (one company).

### Phase A — Foundations (nothing visible changes)

| # | Task | Done when | Size |
|---|------|-----------|------|
| 8.1 | `companies` table + `Company` model (name, slug, status, created_at); migration creates company #1 from the current `company_settings` row and links it (`company_settings.company_id`) | Existing app unchanged; company #1 exists | S |
| 8.2 | `users.company_id` (backfilled to #1, required, indexed); `User::company()` | All users belong to company #1 | S |
| 8.3 | `CurrentCompany` service (set from the logged-in user; set explicitly in commands, jobs, tests) + `BelongsToCompany` trait (global scope filtering on the current company, fills `company_id` on create, throws if no company is set) — applied to no model yet | Trait unit-tested on a test model | S |
| 8.4 | Isolation test helpers: `TwoCompanies` setup (A and B with an admin, RH, employee each), `assertCannotSee()` / `assertNotFoundFor()` helpers; `UserFactory` gets a company by default | Helpers used by one sample test | S |
| 8.5 | Apply `BelongsToCompany` to `User`; login, password reset, invitations and user lists stay inside the company | Users of B invisible to A; tests green | M |

### Phase B — Make each module per-company (one task each)

Each task: add `company_id` (nullable → backfill #1 → required, index), apply
the trait, turn app-wide unique indexes into `(company_id, …)`, fix any raw
`DB::table` query, add isolation tests.

| # | Task | Watch out for | Size |
|---|------|---------------|------|
| 8.6 | Departments, sites | Unique names per company | S |
| 8.7 | Holidays | `Holiday::keys()` cache keyed by company (+ site); seed the national holidays for each new company | S |
| 8.8 | Company settings per company (`CompanySetting::current()` → current company's row); branding shared prop, logo route `/brand/logo` per company | Guests (sign-in page) need the company too — until 8.23 fall back to #1 | M |
| 8.9 | Leave rules per company: move `config/conge.php` rules (allowance, caps, carry-over, half days, documents…) to a `leave_settings` JSON on the company; config values become defaults | `LeaveCalculator` reads the company's rules | M |
| 8.10 | Leave requests: `demandes`, `demande_events`, `demande_documents`, approval delegations | Audit trail has no FK — add `company_id` explicitly | M |
| 8.11 | Attendance: records, corrections, schedule | Schedule already lives in company settings (8.8) | S |
| 8.12 | Employee record: profiles (`cin_hash` unique per company), contracts, career changes, employee documents | Encrypted fields unchanged | M |
| 8.13 | Attestations | Numbering `ATT-YYYY-NNNN` per company | S |
| 8.14 | Payroll runs + payslips | Journal, CNSS list and e-BDS file only for the run's company | M |
| 8.15 | Payroll rates per company: `config/payroll.php` → company settings (defaults copied at creation; since 2026-12-22 only the company's own changes, by year), editable by Admin | Payslip calculator reads company rates | M |
| 8.16 | Performance: campaigns, reviews, objectives | One open campaign per company | S |
| 8.17 | Recruitment: job offers (slug unique per company), candidates, interviews; careers page shows only the company's offers | Public page has no logged-in user — company from the URL (until 8.23: #1) | M |
| 8.18 | Data protection: access log, retention, export; `privacy:retention` loops over companies | Each company's CNDP number/contact | S |
| 8.19 | Notifications & background jobs: `reminders:send` loops over companies and sets `CurrentCompany`; reminder logs, invitation tokens; queued jobs carry the company | A reminder never lists another company's people | M |
| 8.20 | Reports: overview, indicators (Excel/PDF), payroll export, org chart, calendar + iCal feeds, Excel import/template | Token feeds resolve the company from the user | M |
| 8.21 | Files: store uploads under `companies/{id}/…` (documents, certificates, CVs, logos, imports) + command that moves existing files of #1 | Old paths keep working until the move ran | M |
| 8.22 | Safety audit: search for `withoutGlobalScopes`, `DB::table`, raw SQL, queries in commands; one test per route that company B gets 404/403 on every company-A URL (generated from the route list) | Full PHP suite + e2e green | M |

### Phase C — Subdomains and sign-up

| # | Task | Done when | Size |
|---|------|-----------|------|
| 8.23 | Subdomain routing: `{slug}.domain` sets `CurrentCompany` (guests included); unknown slug → 404; a user can only log in on their company's subdomain; local dev with `*.localhost`; wildcard domain on Laravel Cloud (DEPLOY.md) | Company #1 works on its subdomain | M |
| 8.24 | Main domain = public site: product presentation, modules, prices (50 DH / 40 DH yearly, price calculator), "Créer mon espace" | Page translated FR/AR/EN | M |
| 8.25 | Sign-up: company name, subdomain (checked, reserved words), admin name/e-mail/password, billing cycle, terms + CNDP; creates company, defaults (settings, holidays, leave + payroll rules), first Admin, e-mail verification; redirects to the subdomain | New company usable end to end; rate-limited | M |
| 8.26 | Welcome checklist on the new company's dashboard: logo/colors, departments, schedule, import employees, invite them | Disappears when done or dismissed | S |
| 8.27 | Company "Abonnement" page for the Admin: plan, billing cycle, active employees, next invoice estimate, change cycle | Admin only | S |

### Phase D — Super-admin (platform owner)

| # | Task | Done when | Size |
|---|------|-----------|------|
| 8.28 | Separate `platform_admins` table + guard, login on `admin.domain`, command `platform:admin` to create one; no access to company pages | Company users can't reach it and vice versa | S |
| 8.29 | Companies list: name, subdomain, status, cycle, active employees, sign-up date, last activity; search/filter | Counts only, no personal data | S |
| 8.30 | Company detail: usage per module (requests, clock-ins, payslips, reviews, applications per month), active users, last logins, invoices; suspend / reactivate | Suspended company sees a "compte suspendu" page | M |
| 8.31 | Platform dashboard: companies by status, total employees, monthly revenue, yearly vs monthly, sign-ups per month chart, companies inactive 14+ days ("à risque") | Numbers match the lists | M |
| 8.32 | Support access ("voir en tant que"): only if the company Admin allowed it, time-limited, read-only, written to the company's access log | Company Admin sees who looked and when | M |

### Phase E — Billing (simulated)

| # | Task | Done when | Size |
|---|------|-----------|------|
| 8.33 | `invoices` table + numbering; monthly command: active employees during the month × 50 DH (yearly companies: 40 DH × employees × 12 at the start of their year, adjustment for added employees) | Amounts tested on edge cases (hire/leave mid-month) | M |
| 8.34 | Invoice PDF + list on the company's Abonnement page | Downloadable by the company Admin | S |
| 8.35 | Super-admin marks an invoice paid (date, method, reference); unpaid 15 days after due → company read-only (can log in, view, export; can't create or edit) with a banner; paid → back to normal | Read-only middleware tested | M |
| 8.36 | Company closes its account: full data export (ZIP), then deletion after 30 days (command) | Other companies' data untouched | M |

### Phase F — Finish

| # | Task | Done when | Size |
|---|------|-----------|------|
| 8.37 | Demo platform: `demo:reset` builds 4–5 fictional companies of different sizes/cycles/statuses (one late payer, one inactive) + a super-admin, so every dashboard shows realistic numbers | Platform dashboard looks alive | M |
| 8.38 | E2E: sign-up → new company → import → leave request; company B can't see A; super-admin flows | New e2e specs green | M |
| 8.39 | Docs: README, DEPLOY.md (wildcard domain, scheduler), Aide pages for the company Admin and the super-admin | — | S |
| 8.40 | ✅ (done 2026-12-22: `CompanyHost::single()`, on by itself on `*.laravel.cloud`) One address for every company, for a host without subdomains: sign-in chooses the company, public links name theirs, platform administration at `/plateforme`; subdomains come back with a domain | Whole suite, isolation included, passes in both modes | M |

### Suggested order

1. **1.1, 1.2, 3.1** — quick wins that remove real blockers.
2. **2.1 → 2.2 → 2.3** — employee records unlock accurate balances.
3. **2.5, 2.6, 2.9** — the features HR will notice most.
4. **1.3, 1.4, 3.2** — robustness.
5. **1.5** when it's time to deploy; **section 5** before showing it to anyone.
6. **6.1 → 6.2 → 6.3 → 6.16 + 6.15** — sick leave, attestations, contracts, then demo data and branding: the shortest path to being seen as an HR application.
7. **7.1 → 7.2 → 7.3 → 7.4** — offboarding, training, expense reports and the yearly tax filing: the whole employee lifecycle, hire to exit. 7.5 to 7.10 are done too. Then the rest.
8. **Section 8 strictly in order, one task at a time** (8.1 → 8.39): foundations, then one module at a time with isolation tests, then subdomains, super-admin and billing. Deploy after each phase.
9. **Section 9**: 9.1 → 9.4 (front-end only, real facts), then 9.5 (public demo), 9.6 (mid-year import) before selling to companies that switch mid-year; 9.7+ once there are real clients.

## 9. Public site: a home page that sells

The bare domain's home page (`Site/Home.tsx`) after 8.24, compared with
leading HR software sites (Factorial, PayFit, and an agency review of 13 HR
tech sites, December 2026). What they all have: two ways in from the hero
(sign up / see a demo), ratings and customer counts, client logos and quotes,
named integrations, a security block one click away, content by company size
or sector, FAQ, final call to action.

**Done (December 2026):** hero with a real screenshot of the app (demo company
Atlas Distribution, `public/images/site/`) and the phone view; "built for
Morocco" strip (Code du travail, CNSS, loi 09-08, three languages); four
module sections with screenshots; the five roles; three start-up steps;
pricing calculator; FAQ (6 questions); final call to action; all in FR/AR/EN.

**Rules:** only real facts and real screens — no invented clients, logos,
quotes, ratings or numbers; every new string translated (ar/en); keep the
Aide pages, README and the page in step when a fact changes.

| # | Task | Done when | Size |
|---|------|-----------|------|
| 9.1 | ✅ (done: `/securite` page, home block, footer link; figures read from the config the app applies; hosting and backups from `config/site.php`, hidden until set) "Sécurité et données" block on the home page + its own page (`/securite`): loi 09-08, access log, support enters only with the Admin's permission (read-only, time-limited), ZIP export, deletion 30 days after closing, hosting place and backups once deployed | Reachable in one click from the home page and the footer | S |
| 9.2 | ✅ (done: « Avec les outils que vous utilisez déjà » on the home page, a test ties each name to its route) Named tools row: e-BDS / Damancom (CNSS), Excel import and export, PDF payslips and attestations, leave calendar in Outlook / Google Agenda (ICS feed) | Each name matches a working feature | S |
| 9.3 | ✅ (done: table on the home page, plus an honest price row where Excel wins) "Excel ou Tadbir RH" comparison table: balances, CNSS, approvals, history, phone, access rights | Short, honest, no competitor named | S |
| 9.4 | ✅ (done: three phone screenshots of the demo employee — leave request, « Mes pointages », « Mes bulletins de paie »; on the way, the app's top bar no longer widens the page on phones) "Côté employé" strip: phone screenshots of a leave request, clocking in and a payslip — the page speaks to the employees, not only to the buyer | Screenshots from the demo data | S |
| 9.5 | ✅ (done: `demo:refresh` rebuilds only the demo company each night — `demo:reset` wipes everything and refuses production; status `demo` at `demo.{domain}`, read-only for everyone, profile choice, no e-mail, never invoiced or counted) Public demo: "Essayer la démo" button signs the visitor into a read-only demo company (reset every night by `demo:reset`); no sign-up needed | Visitor can browse but not change anything; no real e-mail ever sent | M |
| 9.6 | ✅ (done: two import columns « Report année précédente » / « Congés déjà pris cette année » → users.opening_year/_carried_days/_taken_days, for the year of the switch only; LeaveCalculator adds them to carry-over and used days; home step + FAQ + Aide) Mid-year switch: opening leave balances (and days already taken) in the Excel import, explained on the home page and in the FAQ | A company starting in June gets the right balances | M |
| 9.7 | ✅ (done: #secteurs on the home page, tabs Distribution → Pointage, Clinique → calendrier, Boulangerie → pointage téléphone + heures de nuit/dimanche, Conseil → entretiens annuels; PublicSiteTest checks each route and screenshot) "Pour votre secteur" tabs (distribution, clinique, boulangerie, conseil): one real need per sector, with its screen | Each tab shows a feature that exists | S |
| 9.8 | Proof slot: client logos, quotes and "X entreprises, Y employés" from the platform's own counts — only once there are real clients who agreed | Hidden until there is real data | S |
| 9.9 | ✅ (done: the owner answers; /contact page + form e-mailed to SITE_CONTACT_EMAIL (else MAIL_FROM_ADDRESS, visitor as reply-to, nothing stored, honeypot + throttle); WhatsApp and phone from SITE_CONTACT_WHATSAPP / SITE_CONTACT_PHONE, hidden until set; Contact in header and footer) Contact: WhatsApp / phone / contact form in the header and footer (decide who answers) | — | S |
| 9.10 | ✅ (done: /guides/{calcul-conges-payes-maroc, declaration-cnss-e-bds, jours-feries-maroc}, French, figures from config/conge.php, config/payroll.php and Holiday::NATIONAL; footer links, /sitemap.xml, canonical + JSON-LD) Guides for search engines: "Calcul des congés payés au Maroc", "Déclaration CNSS e-BDS", "Jours fériés au Maroc" | Pages linked from the footer | M |
| 9.11 | ✅ (done: « Planning des équipes » row after Pointage; « Les autres modules, sans supplément » (`#autres-modules`): six tiles, each with a piece of its own screen — Formation et compétences, Notes de frais, Prêts et avances, Arrivées et départs, Santé au travail, Matériel —, a phone version of the wide ones, then six smaller features by name; "Les huit modules inclus" → "Tous les modules inclus"; PublicSiteTest checks routes, pictures and translations. The DGI tax return is left out on purpose: its format is not verified) Every module of the app on the home page, not only leave, clocking, payroll and recruitment | Each one shown on its real screen, FR/AR/EN | M |

**Not planned:** an "AI" section (no named task it would do), a launch offer
or free trial (decision: no trial).

## 10. HR analytics: from figures to insights

The « Indicateurs RH » page (6.8, 6.18; `App\Services\HrIndicators`) already
gives absence rate, headcount, turnover, seniority, payroll cost and expiring
days as tables and an Excel / PDF report. This section adds charts, absence
patterns, simple forecasts and alerts, using plain statistics in PHP: no new
runtime, nothing extra to deploy on Laravel Cloud.

**Rules for every task below:**
- Numbers come from services in `App\Services\Analytics\` (or `HrIndicators`)
  that use the models, so the company filter applies; never raw SQL across
  companies. Each new page or export gets an isolation test (`TwoCompanies`):
  B sees none of A's figures, next to a check that A does.
- Admin and RH only, unless a task says managers see their own team.
- Groups smaller than 5 people are not shown on their own (merged into
  « Autres ») so nobody's salary or sickness can be worked out.
- Individual scores are a prompt for a conversation, never a sanction: the
  page says so, and viewing them goes to `PersonalDataAccess`.
- Forecasts show a range and say "pas assez d'historique" when there are
  fewer than 2 years of data; they are tested on fixed data.
- Every string in FR/AR/EN; numbers on screen = numbers in the Excel / PDF
  report; Aide page (Administrateur / RH guide) and README kept in step.

| # | Task | Done when | Size |
|---|------|-----------|------|
| 10.1 | ✅ (done: `components/indicators/charts.tsx`, React.lazy so Recharts is its own chunk; drawn from the same monthly rows as the tables; headcount line + hires/departures columns with synced tooltips, absenteeism line, payroll columns; Arabic months run right to left) Charts on « Indicateurs RH »: add Recharts (loaded only on that page), monthly headcount with hires / departures, absenteeism rate, payroll cost; tables stay below the charts; readable in dark mode, RTL and on phone | Charts match the existing tables; bundle size of other pages unchanged | S |
| 10.2 | ✅ (done: « Absences répétées », `App\Services\Analytics\AbsencePatterns`; sick leave + unjustified attendance absences; Friday + Monday is one stop and counts as next to a rest day; share compared with chance; list and each employee opened logged) Absence patterns: Bradford factor per employee over the last 52 weeks (stops² × days, sick and unjustified absences), share of short absences next to a weekend or holiday, list sorted by score with the stops behind it | RH sees why a score is high; each view logged; edge cases (stop over a weekend, over the year end) tested | M |
| 10.3 | ✅ (done: « Couverture des équipes », `App\Services\Analytics\TeamCoverage`; threshold = leave rule `coverage_threshold`, set on that page; warning on « Mon équipe » and in the HR edit form, from accepted leave + the request) Team coverage: per department and day, share of people away (approved + pending); heatmap over the next 3 months; a coverage threshold in the company's leave rules (default 30 %); warning on the approval screen when accepting a request would cross it | Manager sees the warning before deciding; threshold per company | M |
| 10.4 | ✅ (done: `App\Services\Analytics\BalanceForecast`, « Prévision au 31 décembre » on « Indicateurs RH » for the current year; horizon = contract end when earlier; carried days expiring unused = lost; October `BalanceForecastReminder` once a year per manager) Balance forecast: per employee, days that will be lost or carried over on 31 December at the current pace; list on « Indicateurs RH »; in October the manager gets one reminder listing the team members concerned | Forecast tested on mid-year hires and part-year contracts | S |
| 10.5 | ✅ (done: `App\Services\Analytics\AbsenceForecast`, « Prévision des absences » on « Couverture des équipes »; rate per person from the same month of up to 5 past years, ≥ 2 years needed; past months recomputed from earlier years, shown next to the actual) Absence forecast: expected sick and planned leave days for the next 3 months per department, from the same months of past years (seasonal average, low–high range), next to what actually happened once the month is over | Past forecasts can be checked against reality on the page | M |
| 10.6 | ✅ (done: « Recrutement et rémunération », `RecruitmentFunnel` + `PayAnalytics`; stage history in `candidate_stage_changes` from `Candidate` model events; current counts = board columns, tested) Recruitment funnel and pay spread: conversion and median time between the 6 stages per offer; payroll cost year on year per department; salary median and quartiles per job title (groups < 5 hidden) | Funnel matches the recruitment board's counts | M |
| 10.7 | ✅ (done: `YearEndExtras` + `YearEndTables`, the same tables in the Excel sheets and the PDF pages; tested against the pages' props) Excel / PDF report: add the new figures (coverage, forecasts, funnel, pay spread) to the year-end report | Same numbers as the page | S |

**Later, as a separate portfolio project (not in the app):** an anonymised
export of the demo platform (IDs only, no names, CIN or contact details) and a
Python notebook repo (pandas, scikit-learn) analysing it: cleaning, the
analyses above, an attrition model, and an honest note that the demo data is
generated, so the model shows the method, not real findings. A Python service
(FastAPI, nightly scores stored in a table) only if a real company with real
history asks for it, and after the data-protection pages cover it.
