# Tadbir RH

HR software for Moroccan SMEs, sold online (SaaS): leave, attendance, shift planning, payroll, recruitment, reviews, training, expenses, equipment and occupational health, with one space per company. Built with **Laravel 12**, **React + TypeScript**, and **Inertia.js**.

The product's name is the `APP_NAME` setting: pages, e-mails, PDFs, the logo letter and the tab icon all read it from there.

**[Live site](https://conge-4-production-b5qqg7.laravel.cloud)** · **Live demo** (no sign-up, read-only, fictional company), as [HR](https://conge-4-production-b5qqg7.laravel.cloud/essayer/rh), [manager](https://conge-4-production-b5qqg7.laravel.cloud/essayer/manager), [employee](https://conge-4-production-b5qqg7.laravel.cloud/essayer/employe) or [administrator](https://conge-4-production-b5qqg7.laravel.cloud/essayer/admin)

![HR overview: absences, requests to handle, attendance of the day, CNSS files and contracts to follow](public/images/site/app-overview.jpg)

## Screenshots

The interface is in French, Arabic (right to left) and English. All the people shown are fictional.

| Shift planning | HR indicators |
|---|---|
| ![Weekly shift planning by team](public/images/site/planning.jpg) | ![Headcount, turnover, absenteeism and payroll cost](public/images/site/indicateurs.jpg) |
| **Attendance** | **Recruitment** |
| ![Attendance of the month, lateness and overtime](public/images/site/pointage.jpg) | ![Job offers and candidates](public/images/site/recrutement.jpg) |

On an employee's phone: asking for leave, clocking in and out, payslips.

<p>
  <img src="public/images/site/employe-demande.jpg" width="240" alt="Leave request form on a phone">
  <img src="public/images/site/employe-pointage.jpg" width="240" alt="Clocking in and out on a phone">
  <img src="public/images/site/employe-bulletins.jpg" width="240" alt="Payslips on a phone">
</p>

## Features

- Employees submit leave requests (`demandes`) and can edit or delete them while they are still pending.
- Admins see every request, accept or refuse them, and manage user accounts.
- Employees get an in-app notification when a request is accepted or refused.
- Business rules, enforced on the server (configurable in `config/conge.php`):
  - Days are counted in **working days**: Monday to Friday, excluding public holidays. Fixed-date Moroccan holidays are listed in the config. Religious holidays move every year, so add them as `YYYY-MM-DD` entries.
  - Each employee has **18 days of annual leave (`annuel`) per calendar year**, checked when an admin accepts a request. A request that spans New Year counts toward each year separately.
  - `mariage` and `deces` each take **2 days** from the 18, whatever their length (the rest is paid). The deduction counts in the year the leave starts.
  - `naissance`, unpaid leave (`sans_solde`) and `recuperation` are tracked but don't use up the 18 days.
  - Per-type caps: `mariage` up to 4 working days, `naissance` and `deces` up to 3.
  - A request can't overlap another pending or accepted request from the same employee, and can't consist only of weekends or holidays.
  - Employees can't request leave starting in the past. Admins can, to record it after the fact.
  - The request date (`date_demande`) is set by the server when the request is submitted.
  - Admins can file a request on behalf of an employee.
  - A `recuperation` request requires a comment.
- **Sick leave** (`maladie`): declared, not approved by the manager. It goes straight to HR and the manager only gets an information notice (no medical detail). The employee can declare it up to 2 days after it started (art. 271, `sick_leave_backdate_days`); HR can enter older ones. HR accepts it once the medical certificate is attached. It never uses the annual allowance. Days off are counted in working days like other leave (payroll export column **Maladie**), and the calendar days the CNSS counts are shown too. From 4 calendar days (`cnss_min_days`) the CNSS dossier must be filed within 30 days (`cnss_filing_days`): **Vue d'ensemble** lists the ones not filed yet with their deadline, and HR records the filing date with **Dossier CNSS** on **Gérer les demandes**. The employee page shows the year's sick days.
- **Personal data** (CIN, CNSS number, birth date and place, family situation, address, personal contact, bank and RIB, emergency contact) lives on each employee's page (`/admin/users/{id}`), editable by admins only. The employee can read their own under **Paramètres → Données personnelles**; managers and colleagues never see it. CIN, CNSS, RIB, address and phone/e-mail are encrypted in the database with `APP_KEY`: **never change `APP_KEY` in production** without listing the old key in `APP_PREVIOUS_KEYS`, or that data becomes unreadable. RIBs are checked with their 2-digit key (mod 97).
- **Import from Excel** (**Gestion des employés → Importer depuis Excel**, Admin and RH): download the template (sheet *Employés*, plus an example and instructions), one row per employee: name, work e-mail and hire date are required; matricule, department (created if new), job title, manager (e-mail or matricule, in the app or in the same file), personal data (CIN, CNSS, RIB…) and the current contract (type, category, dates, gross salary) are optional. Uploading a file is a **dry run**: nothing is saved, every row is checked (same rules as the forms: RIB key, CIN unique, dates…) and gets one outcome: created, updated (with the columns that change), already up to date, or rejected; the four add up to the rows read. HR corrects the file, or **imports the valid rows and leaves the rejected ones out**; the rows saved are saved together or not at all, a row whose manager is rejected is rejected too, and nothing is saved if new rejects appeared since the dry run. The **rejects file** has one line per problem (row, column, value, reason) and the rejected rows in the template's columns, to correct and send back as it is. An employee already in the app (same e-mail or matricule) is updated, empty cells change nothing, and a row that changes nothing writes nothing, so **the same file can be imported again without duplicates**. Past imports are listed with their counts (`employee_import_runs`); their rejects files hold personal data and are deleted after 30 days, uploads never confirmed after 1 day (`imports:prune`). At most 500 rows per file; RH cannot change Admin/RH/Paie accounts this way. New accounts have no password: **Envoyer les invitations** e-mails each one a link to choose it, valid 7 days (own token table, `invitations` password broker); a single invitation can also be sent from the employee's row menu.
- **Calendar subscriptions (iCal)**: in **Paramètres → Calendrier** each person creates private links that Outlook, Google Agenda or a phone subscribes to (they refresh on their own every few hours). *Mes congés* has their own leave with its type (waiting ones marked « en attente », tentative); managers and delegates also get *Absences de mon équipe*: accepted leave of their team, shown as « Nom – absent(e) » without the type, so nothing like sick leave reaches Google or Microsoft. The link contains a 48-character secret (`/calendrier/abonnement/{token}/me.ics`, rate-limited); « Créer de nouveaux liens » or « Désactiver » cuts the old ones off, and links of deactivated accounts stop working.
- **Delegation**: a manager hands the approval of their team's requests to a colleague for a period (« Mon équipe » → *Délégation pendant une absence*, dates pre-filled with their next leave); HR can set or end it from the manager's employee page. During the period the delegate is notified of new requests, gets the reminders, sees the team's requests on « Mon équipe » (marked *Par délégation de …*) and can approve or refuse them; the manager can still decide too, and each decision records who took it. A delegate never decides on their own request. Ending a delegation early stops it from today.
- **Reminders** (`php artisan reminders:send`, scheduled every weekday at 08:00 Morocco time; public holidays are skipped). A manager is reminded, in the app and by e-mail, of team requests waiting for them for 3 working days, then every 3 working days while they still wait. Admin and RH get **one morning summary** on days with something to do: requests waiting for HR (validated by the manager, without a manager, or sick leave), cancellation and attestation requests, CNSS dossiers, contracts and trial periods ending, documents expiring (and, for the Administrateur, data due for deletion). Employees who have not accepted the data-protection notice 7 days after their account was created get an e-mail, at most once a week. Settings in `config/conge.php` → `reminders`. `--dry-run` lists what would be sent.
  - **The scheduler must run on the server**: add `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1` to the crontab (on a development machine: `php artisan schedule:work`).
- **Personal data protection (loi 09-08)**:
  - **Notice**: every employee must read and accept the information notice (who processes their data, why, which data, what is mandatory, who sees it, where it is kept, how long, their rights, the CNDP receipt number) at their next sign-in. It stays available from the user menu (**Protection des données**). Its text is in `App\Services\PrivacyNotices`; every change is a new version (`privacy_notices`), and who accepted which, and when, is kept (`privacy_acceptances`). A change of substance (the app's text, the retention periods, where data is kept) asks everyone again; a new contact or CNDP number does not.
  - **Access log**: each time someone views or changes another person's file, personal data, contract, folder document, leave certificate or attestation, or exports their data, it is logged (who, whose, what, when, IP; field names only, never values). Only the Administrateur can read it; nobody can edit it.
  - **Tamper-proof**: in each company, log entries are numbered and chained by their hashes (HMAC, key derived from `APP_KEY`), so an entry changed, removed or added directly in the database shows. The log page says « Journal intact » or gives the first broken entry; `php artisan audit:verify [--company=id|slug]` does the same and runs every night (04:00), reporting a broken log to Sentry. The Excel export (same filters, 5,000 entries at most) carries the last entry's hash: a file kept by the company shows later whether the log was rewritten. Limits: this detects tampering, it does not prevent it; someone holding both the database and `APP_KEY` could rebuild the chain; entries older than this feature are guaranteed only since the day they were sealed (the migration).
  - **Right of access**: the employee downloads a ZIP of everything held about them (`resume.pdf`, `donnees.json`, their documents, and who in HR consulted their data); HR can export it from the employee page, with HR's own notes. Nothing still under way is in the employee's copy (payslip not locked, open review, settlement not validated), nor a disciplinary file, which HR hands over. Not possible during a support visit.
  - **Retention**: medical certificates 2 years after the leave; personal data, folder and attestations 5 years after departure; anonymization 10 years after departure; unsuccessful applications 2 years. These are defaults (`config/conge.php` → `retention`): each company sets its own on **Protection des données**, within `App\Support\RetentionRules::LIMITS`. No Moroccan text found sets them (CNDP deliberation 298-AU-2014, art. 6: no longer than needed): have them confirmed by a lawyer. The Administrateur confirms each deletion there (or `php artisan privacy:retention --apply`). Anonymizing keeps leave, hours, ratings and payslip amounts, without who they were about; the access log keeps its entries. People anonymized by an older version of the app are listed again, to finish the job. `PersonalDataCoverageTest` fails when a new table about people is forgotten.
  - **Register of processing activities** (Administrateur, `/admin/privacy/registre`): nine entries proposed, to correct and complete; exported to PDF and to Excel (with the versions of the notice and who accepted them). The CNDP steps (authorization request, transfer abroad if the host or e-mail provider is outside Morocco) are dated on **Protection des données**. The CNDP number and privacy contact are set on the **Entreprise** page.
- **Org chart** (**Organigramme**, every employee): who reports to whom, from the "Responsable" links between active employees. Managers branch out; the rest of each team is stacked in one card under its manager to keep the chart narrow. Teams can be collapsed, and the search (name, job title, department; accents ignored) opens the right branches and scrolls to the person. On a phone it becomes an indented list. Only names, job titles and departments are shown; Admin, RH and Paie can click a name to open the employee page. Someone whose manager left moves to the top; people with neither manager nor team are listed below the chart so HR can attach them.
- **HR indicators** (**Indicateurs RH**, Admin/RH/Paie), per year and optionally per department: headcount at each month end, hires, departures, turnover (departures ÷ average month-end headcount), average seniority, absenteeism (sick + unpaid days ÷ theoretical working days; annual leave, recovery and family events are reported apart as planned leave), sick days and stops, unused leave per employee and carried-over days about to expire. The current year stops today. Charts (Recharts, downloaded only on this page) show the monthly headcount with hires and departures, the absenteeism rate and the payroll cost, drawn from the same monthly rows as the tables below them. **Bilan annuel (Excel)** downloads the same figures (summary, monthly, departments, every employee's unused days). Only booked leave counts; an employee is employed from the hire date until the account is deactivated.
- **Year-end report, §10 sections** (`App\Services\Analytics\YearEndExtras` → `YearEndTables`, one list of tables read by both the Excel workbook — one sheet each — and the PDF — one page each, so they cannot disagree): payroll per department vs last year (every year), then for the current year the balance forecast (with the report's filters, same query as the page), team coverage (peak, day of the peak, days over the threshold), absence forecast, recruitment funnel and pay spread, from the same services as their pages. A report filtered by department or site keeps only the balance forecast; Paie's leaves out the Admin/RH pages (coverage, absence forecast, funnel, pay spread).
- **Year-end balance forecast** (on **Indicateurs RH**, current year, `App\Services\Analytics\BalanceForecast`): per active employee, annual leave left on 31 December, or at the end of a contract that ends earlier this year, at the current pace. Pace = allowance days taken so far ÷ months worked this year; still to come = the larger of leave already accepted for later and pace × months left. Carried-in days are used first; those expiring before the horizon unused are counted as lost. Listed when at least 5 days are left or some are lost. In October, the morning reminders (`reminders:send`) send each manager one notice a year listing the team members concerned (`BalanceForecastReminder`, logged in `reminder_logs` as `balance_forecast`).
- **Absence forecast** (on **Couverture des équipes**, `App\Services\Analytics\AbsenceForecast`): expected working days of sick leave and of planned leave (annual, recovery, family events; unpaid excluded) for the current month and the next two, per department (under 5 people → « Autres ») and for the whole company. For each past year (up to 5, from the month of the first accepted leave) the same month gives a rate = days ÷ people in the group on the 15th; expected = average rate × people on the 15th of the target month, range = lowest–highest rate × the same people; under 2 years → no forecast. The last 3 months show the forecast recomputed from the years before them next to what happened (nothing is stored), with a count of how many fell within the range.
- **Recruitment and pay** (**Recrutement et rémunération**, Admin/RH, `/admin/recrutement-remuneration`): recruitment funnel per offer (`App\Services\Analytics\RecruitmentFunnel`) from `candidate_stage_changes`, written by `Candidate` model events wherever a stage changes (existing candidates backfilled with their application and current stage). Reached = got at least that far (a later stage counts the earlier ones; a rejected candidate counts up to the stage they left); conversion = reached next ÷ reached previous; time = median days between entering both stages, over candidates with both dated. « Où en sont les candidats » = current stage counts, the board's columns. `App\Services\Analytics\PayAnalytics`: payroll cost per current department over January–current month vs the same months last year (same definition as Indicateurs RH), and pay spread per job title (Q1, median, Q3 of today's gross salary, active employees; titles under 5 people are not shown alone: their holders, and people with no title, are grouped by the staff category of the contract in force, again only groups of 5 or more; each person is in one group at most, the rest only counted). Quantiles: `Stats::quantile` (QUARTILE.INC).
- **Team coverage** (**Couverture des équipes**, Admin/RH, `App\Services\Analytics\TeamCoverage`): heatmap of the share of each department away per working day over the next 3 months (accepted leave and pending requests; half days count 0.5; departments under 5 people merged into « Autres »), with a table view. The company sets its threshold there (leave rule `coverage_threshold`, 30 % by default). A request still waiting for a decision gets a warning on « Mon équipe » (manager) and in the HR edit form when accepting it would put its department above the threshold on any day, counting accepted leave plus that request.
- **Repeated absences** (**Absences répétées**, Admin/RH, `App\Services\Analytics\AbsencePatterns`): Bradford factor per active employee over the last 52 weeks (stops² × days). Absence days are sick leave not refused or cancelled (half days count 0.5) and, once attendance tracking has started, days the attendance page marks absent; consecutive absence days are one stop, weekends and holidays in between do not break it, and the window rolls so a stop over 31 December counts once. Short stops (2 working days or less) next to or around a rest day are counted and compared with the share a random day would give. RH opens an employee to see the stops behind the score. The page says a score starts a conversation, never a sanction; the list and each employee opened go to the personal data access log.
- **Branding**: the company name, logo and accent color set on the **Entreprise** page appear in the sidebar header, on the sign-in and password pages and on attestations. Without a logo, a badge with the company's initials in the accent color is shown; without a company name, the app shows its own name. The logo is served publicly at `/brand/logo` (the sign-in page needs it). In dark mode the company name is shown in white for contrast.
- **Attestations** (de travail, de salaire) as PDF (barryvdh/laravel-dompdf). The employee asks under **Paramètres → Mes attestations** (optional purpose: visa, bank…); Admin and RH get an in-app + e-mail notification, then **Délivrer** or **Refuser** (with a reason) on the **Attestations** page, or issue one directly from the employee page. Each issued attestation gets a yearly number (`ATT-2026-0001`) and a frozen, encrypted copy of what it prints, so downloading it later gives the same document. The PDF carries a **QR code** (chillerlan/php-qrcode) to a public page on the company's subdomain, `/verifier/{code}`, which tells whoever received it whether it is genuine or revoked: type, number, issue date, company and the employee's initials, never the full name, CIN, salary or reason. Admin and RH can **Révoquer** an issued attestation (reason required, employee notified, PDF no longer available). It needs the company details (**Entreprise** page: name, address, city, signatory; ICE, RC, IF, CNSS and a PNG/JPG logo are optional), the employee's CIN, and for a salary attestation the gross monthly salary of the current contract (stored encrypted on the contract; amounts are also written in words). Nobody issues their own; Paie reads. The PDF uses the DejaVu Sans font bundled with dompdf (accents OK); the server needs the `mbstring` and `gd` PHP extensions.
- **Arrivals and departures** (**Arrivées et départs**, `/admin/arrivees-departs`; roadmap 7.1). Checklists: each company has an arrival and a departure template (`checklist_template_items`, the defaults of `ChecklistKind::defaults()` on first use); a task's owner is RH, the employee's manager, the employee, or a named person (the IT person: there is no IT role); its due date is N days from the hire date or the last day. HR starts a checklist from the employee file, which copies the template (later template changes never touch it); the owner (or HR, except on their own checklist) ticks it, from the dashboard (« Vos tâches d'arrivée et de départ ») or the file. Departures (`departures`, settlement encrypted): reason, notification date, notice (suggested from `config/offboarding.php`: category × seniority, décret 2-04-469), last day; recording one starts the departure checklist and computes the final settlement (`App\Services\FinalSettlement`, gross): last month pro rata (0 when already on a locked payslip), leave not taken on the last day × salary ÷ 26, notice not worked × salary ÷ 30, art. 53 dismissal indemnity after 6 months (96/144/192/240 hours per year of service by band × salary ÷ 191), and other sums HR types. HR may change each amount, then locks it (reopen possible). PDFs: certificat de travail (jobs held from the career history) and reçu pour solde de tout compte once locked (60-day mention, art. 74). `departures:close` (daily 01:00) deactivates the account after the last day and ends the contract in force. Admin and RH change; Paie reads; every step goes to the personal-data access log.
- **Training** (**Plan de formation**, `/admin/formations`; roadmap 7.2). A yearly plan of trainings (budget, provider or in-house, skill developed) with their sessions (dates, hours, cost), participants (notified) and attendance (from the first day; hours, level reached). Training needs written in annual reviews (this year's and last year's campaigns) are listed under the plan: HR links each to a training or creates one from it. OFPPT / CSF refunds are followed per session (to file, filed, refunded, refused; `config/training.php` holds the indicative deadline): the app never computes the refund, whose rates and ceilings are OFPPT's. **Compétences** is the skills matrix (levels 1–4): HR sets any level, managers and today's delegates their team's on **Formations**, an attendance sheet its participants'; nobody their own. Admin and RH change; Paie reads; the employee sees their own under **Formations**.
- **Expense reports** (**Notes de frais**, `/notes-de-frais`; roadmap 7.3). The employee adds expenses, each with a receipt (photo or PDF on the private disk), and sends the report; the manager or today's delegate, then HR, approve or refuse it (straight to HR without an active manager; nobody decides their own; a refused report can be corrected and sent again). Categories have an optional ceiling per expense (none by default): above it, the accepted amount is the ceiling unless HR changes it, never above what was spent. HR and Paie follow everything on **Suivi des notes de frais**. An approved report is added to the next payslip prepared or recalculated, as a non-taxable line outside gross, contributions, tax and payroll cost, and counts as paid back once that month is validated; or it is marked as paid back outside payroll.
- **Disciplinary records** (**Dossiers disciplinaires**, `/admin/disciplinaire`; roadmap 7.5). Warning, reprimand or suspension, one case at a time: facts, summons, hearing, written decision, delivery, with the Labour Code's deadlines (art. 37, 38, 62, 63; `config/discipline.php`) and three PDFs to sign (convocation, procès-verbal, décision). A suspension, or a second reprimand within 12 months, cannot be decided before the hearing (or its refusal) is recorded; a missed deadline is kept and shown, not blocked. Once delivered, a case can only be cancelled, with its reason. Admin and RH only: RH sees plain employees' cases, nobody their own; the employee, their manager and Paie see nothing (payroll only gets a number of unpaid days for a suspension). Facts, minutes and grounds are encrypted; every view is logged.
- **Equipment** (**Matériel**, `/admin/materiel`; roadmap 7.6). Computers, phones, badges, vehicles and keys, who has them, and one handover slip (PDF, to sign and attach) for everything given on a day; a return slip when items come back. A lost item leaves the stock. In a departure checklist, the task linked to equipment cannot be ticked while something is out and ticks itself at the last return. Admin and RH change; Paie sees it on the employee page; the employee sees what they hold under **Données personnelles**.
- **Occupational health** (**Santé au travail**, `/admin/sante-travail`; roadmap 7.7). Medical visits due (before the trial period ends, every 12 months, 6 under 18, after an accident or more than 3 weeks of sickness: art. 327), booked (the employee is notified) and done: the fitness result and adjustments, never a diagnosis. Work and commuting accidents with each declaration and its deadline (`config/occupational-health.php`: insurer within 5 days of being told, labour office within 5 more, a medical certificate to the insurer within 48 h). These come from a guide to loi 18-12, not the law itself: confirm them with the insurer. Admin and RH only.
- **Pension and health insurance** (**Retraite et mutuelle**, `/admin/retraite-mutuelle`; roadmap 7.8). The company's plans (CIMR, mutuelle), each with the employee's and the employer's share: a percentage of the gross, of the part above the CNSS ceiling (CIMR Al Mounassib), or a fixed amount a month; one plan per staff category when rates differ. Memberships have a start and an end date and count for every month they cover, even in part. On the payslip the employee's share is deducted, and taken off the taxable income unless the plan says otherwise (CGI art. 59-II and IV); the employer's share joins the employer contributions, apart from the CNSS ones in the Excel files. New rates reach payslips calculated afterwards (**Recalculer** on a month being prepared), never a validated month. Admin and RH change them, nobody their own membership; Paie reads. The last day of a departure ends the memberships.
- **Loans and salary advances** (**Prêts et avances**, `/admin/prets`; roadmap 7.9). A loan is deducted every month until paid off, all loans together a tenth of the net salary at most (Code du travail, art. 386), without interest; an advance in one go. Paie can change or put off one month's deduction on the payslip. Repayments count once the month is validated; a direct repayment (cash, transfer) is recorded on the page. If a loan changed after the calculation, the month cannot be sent or validated before **Recalculer**. At a departure HR sees what is still owed: the settlement does not deduct it, since the law only allows a tenth. The employee sees their plans and loans under **Mes bulletins**. Amounts and reasons are encrypted.
- **Shift planning** (**Planning**, `/planning`, and **Horaires et équipes**, `/admin/horaires`; roadmap 7.10). A shift gives the hours of a day, past midnight too; a cycle repeats shifts and days off, by whole weeks or by number of days (ready-made: 2×8, 3×8, continuous 3×8); a team, or everyone without one, follows a cycle from a day on, with a last day for a period such as Ramadan. On **Planning**, HR (or the manager, from today on) changes one person's day: other hours, a day off, or an extra shift paid as overtime; nobody changes their own. Clocking, late arrivals, overtime, absences, leave days, team coverage, indicators and payslips all follow each person's hours; without any team the company's hours apply, as before. A change applies from the day chosen and the days before keep their hours; a past day recalculates attendance, never a validated payslip. A planned shift on a public holiday is paid on top of the monthly salary (Labour Code, art. 223 and 224), at the rate set in **Taux de paie**. The page reminds HR of the legal limits (44 h a week, 10 h a day, 8 h for successive teams, weekly rest, 11 h between two nights) without blocking anything. Everyone sees their next two weeks and the week of their team and department (a colleague away is « Absent », never why), and is told in the app when their hours change; the week prints as a PDF to post. Admin and RH define shifts, cycles and teams; Paie reads them.
- **API for other programs** (**Connexions API**, `/admin/api`, Admin; roadmap 7.13). A read-only REST API at `/api/v1` lets payroll software, a time clock or a dashboard read employees, leave requests (and which ones were deleted), absences day by day and leave balances. One key per program, shown once (only its hash is stored), with what it may read and an end date; the Administrateur can revoke it at any time and sees its calls over 30 days. Why someone is away is a permission of its own, and CIN, CNSS number, RIB, pay, address, certificates and disciplinary records are never available. The key names the company, so the API works the same with subdomains, on one shared address and on a client's server; 120 calls a minute per key. Each key's first reading of the day, per kind of data, goes to the access log; the privacy notice, the processing register and each person's data export name the connected programs, and the first one has everyone accept the notice again. Documentation for whoever writes the connection (French, public): `/documentation-api`, drawn from the OpenAPI 3.0 file `resources/openapi/v1.json`, also served at `/api/v1/openapi.json` for Postman or Swagger; a test compares it with real answers. The public demo has a key to try it on fictitious data.
- **HR deadlines** (7.5 to 7.7): accident declarations, disciplinary steps, medical visits and equipment held by people who left appear on **Vue d'ensemble** and in HR's morning summary (`HrTodo::administration()`); disciplinary cases there by number, never by name.
- **Payroll rates by year** (**Taux de paie**, `/admin/payroll-rates`, Admin). A payslip uses the rates of its month's year (`App\Support\PayrollRates`). `config/payroll.php` holds the 2025 rates, then under `years` what each finance law changed: 2026 (family deduction 600 DH) and law n° 60-26 for 2027 (professional expenses 45 %, family deduction 700 DH, one tax scale per year until 2031). `companies.payroll_settings` keeps only the rates a company changed, by year; such a change carries on until a law or the company changes that rate. Each December, add what the new law changes to `years`.
- **Yearly tax return** (**Déclaration annuelle IR**, `/admin/declaration-ir`; roadmap 7.4, état 9421). Per person totals added up from the payslips of validated months (`App\Services\AnnualTaxReturn`; months under an internship contract go to the trainees' list), with what is missing (months, CIN, CNSS number, address, family situation) and the final settlements, which are paid outside payslips and so not included. HR or Paie enter the tax office's codes, the monthly IR payments and the filing (`tax_returns`), then download an Excel workbook or the Simpl-IR XML file. **The XML follows a transcript of the DGI's specification v2.0 (2015), not the current one: check codes and format by importing it on Simpl-IR, where it only becomes a draft to validate and sign (before 1 March).** Each employee's yearly summary (PDF) is available to HR and Paie, and to the employee under **Mes bulletins** once the year is over and every month validated.
- **Contracts** on each employee page, kept as a history (CDD → renewal → CDI): CDI, CDD, contrat ANAPEC, stage; staff category (cadre, employé, ouvrier); start/end dates (an end date is required except for a CDI); trial period end, which the form suggests from the Labour Code (CDI: cadre 3 months, employé 1.5 months, ouvrier 15 days; CDD: 1 day per week, max. 2 weeks up to 6 months, 1 month beyond) and can be marked renewed. An employee's contracts can't overlap. A CDD/ANAPEC/stage ending, or a trial period ending, within 30 days (`contract_alert_days`) is flagged on the employee page and on **Vue d'ensemble**, and so is a fixed-term contract that ended with nothing after it. The Users list shows the contract in force; the employee reads theirs under **Paramètres → Données personnelles**. Admin and RH edit (not their own), Paie reads.
- **Document folder** on each employee page: contract, CIN copy, residence card, diplomas, CV, RIB, medical aptitude… (PDF/JPG/PNG, 10 MB). Files are stored privately in `storage/app/private/employee-documents` under random names and only served by the app. Admin and RH add, edit, replace or remove them (not in their own folder), Paie reads them, and the employee sees their own under **Paramètres → Mes documents**. Each document can have its own date (signed or issued) and up to 10 tags. **Remplacer** puts a newer file in place and keeps the old one with its dates; the employee gets old versions only in their data export. The **Documents** page (Admin, RH, Paie) searches every folder by title, type, tag, file name or employee, ignoring accents, with filters (type, tag, department, dates, expiry, current or former employees); it does not search inside files. A type can be kept less long than the folder (**Protection des données**), and is then deleted sooner after the departure, once the Administrateur confirms. An optional expiry date flags the document 30 days ahead (`config/conge.php` → `document_expiry_alert_days`) on the employee page and on **Vue d'ensemble**. Back up `storage/app/private` along with the database.
- Roles (`app/Enums/Role.php`):
  - `admin` (Administrateur): everything RH does, plus giving and removing the Admin, RH and Paie roles.
  - `rh` (RH): day-to-day HR: employees, leave decisions, personal data, holidays, departments, payroll export. RH creates and manages **plain employee accounts only**; it can't edit, reset or deactivate an Admin, RH or Paie account.
  - `paie` (Paie, read-only): payroll export, overview, every leave request and the employee files (including RIB and CNSS), without changing anything.
  - `user` (Employé). Managers are not a role: anyone with employees reporting to them approves their requests first.
  - Nobody edits their own personal data; another RH/Admin does. HR pages live under `/admin`.
- Companies sign themselves up on the public site (see **Multi-company platform** below); inside a company, admins create accounts from **Gérer les employés** or import them. An admin can't remove their own admin role, and the last admin can't delete their account.

## Multi-company platform

One installation serves many companies (ROADMAP.md §8). Each company works on its own subdomain, `https://{slug}.{domain}` (locally `http://{slug}.localhost:8000`), and sees only its own data: every company-owned table has a `company_id` filtered automatically (`App\Models\Concerns\BelongsToCompany`), uploaded files live under `companies/{id}/`, and an account only signs in on its own company's address.

**Without a domain** (a free `*.laravel.cloud` address has no subdomains) every company shares one address: the account that signs in chooses the company, careers links name theirs (`/carrieres?espace={slug}`), attestation codes and one-time links find it by themselves, and the platform administration is at `/plateforme`. It turns on by itself on `*.laravel.cloud`; `APP_SINGLE_ADDRESS=true` tries it elsewhere. The data filter is the same in both modes, and CI runs the whole test suite in each.

- **Public site and sign-up** (bare domain): presentation, prices and a price calculator, then **Créer mon espace**: company name, subdomain (checked as you type, reserved words refused), the Administrateur's name, e-mail and password, monthly or yearly payment, terms and data-protection notice. The new space opens signed in; the Administrateur confirms their e-mail, then a **Premiers pas** checklist on the dashboard walks through company details, departments, schedule, employees and invitations. The bare domain's **Se connecter** asks for the space's address. The home page names the tools it works with (e-BDS / Damancom, Excel, PDF, Outlook / Google Agenda), each a working feature. A « Côté employé » strip shows the employee's phone screens (leave request, clocking in, payslips). An "Excel ou Tadbir RH" table compares balances, CNSS, approvals, history, phone, access rights and price. **Sécurité et données** (`/securite`, linked from the home page and the footer) explains company separation, roles, sign-in protection, loi 09-08, support access, export and deletion; its figures come from the config the app applies, and hosting and backups (`SITE_HOSTING_PROVIDER`, `SITE_HOSTING_REGION`, `SITE_BACKUP_DAYS`) appear only once set.
- **Billing (simulated, no payment gateway)**, prices in `config/billing.php`: 50 DH per active employee per month, or 40 DH paid for the year.
  - `invoices:generate` (daily) invoices each month on the 1st for every account open at some point in it; yearly companies are invoiced when their year starts, then a **complément** for employees added, for the months left. Numbers run across the platform (`FA-2027-00001`). Changing cycle waits for the next renewal.
  - The company's **Abonnement** page (Administrateur): plan, active employees, next invoices (estimate), change of cycle, invoices as PDF with their status.
  - The platform marks invoices paid (date, method, reference). One still unpaid 15 days after its due date makes the space **read-only** (sign in, view, export; no creating or changing) with a banner, until it is paid.
  - **Closing the account**: the Administrateur downloads all the company's data (ZIP: one CSV per table, encrypted fields in clear text, and the documents; refused during a support visit), then closes with their password; the data is deleted 30 days later by `companies:delete-closed` unless cancelled. The platform's invoices are kept.
- **Platform administration** on `admin.{domain}` (own accounts, `php artisan platform:admin`): dashboard (companies, active employees, estimated monthly revenue, sign-ups, companies inactive for 14 days), companies list and detail (usage per module, sign-ins, invoices; counts only, never a company's personal data), suspend / reactivate, record payments. With the company's permission (**Protection des données → Accès du support**, 1 to 7 days), **Voir en tant que support** opens its space read-only for an hour; every step goes to the company's access log.
- **Public demo** (« Essayer la démo » on the home page): `demo:refresh` builds *Atlas Distribution* as the demo company at `demo.{domain}` (status `demo`) and rebuilds it every night, touching no other company. `demo.{domain}/essayer/{employe|manager|rh|admin}` signs the visitor in without a password; the space is read-only for everyone (`EnforceDemoReadOnly`), a banner lets them switch profile or create their own space, no e-mail is sent to its accounts, and it is never invoiced, reminded or counted on the platform.
- Scheduled commands: `reminders:send` (weekdays 08:00), `invoices:generate` (05:00), `companies:delete-closed` (03:00), `demo:refresh` (02:30), `departures:close` (01:00), `imports:prune` (01:30, every company), `audit:verify` (04:00, every company that is not closed, the demo included). The others run company by company and skip suspended and closed ones (and the demo).

**On a client's own server** (`APP_ON_PREMISE=true`, package in `deploy/on-premise/`): one company, one address, without the platform around it (no invoices, unpaid lock, public site, sign-up, demo, platform administration or support visits). Docker Compose runs Nginx, the app, the scheduler and MySQL; `install.sh`, `backup.sh`, `restore.sh` and `update.sh` do the rest, and `php artisan app:install` names the company and creates its first Administrateur. `drill.sh` installs a throwaway copy, backs it up, destroys it, restores it and compares; CI runs it too. Guide for the client's IT team (French): [docs/installation-sur-site.md](docs/installation-sur-site.md).

## Architecture

One Laravel application serves the React pages through Inertia: the pages need no API. The one at `/api/v1` is for other programs only (read-only, its own keys) and uses the same services and company filter.

```mermaid
flowchart LR
    B["Browser<br/>React page"] -->|Inertia request| M["Middleware<br/>company, role, read-only"]
    M --> C[Controller]
    C --> F["Form Request<br/>validation"]
    C --> P["Policy<br/>who may do it"]
    C --> S["Service<br/>business rules"]
    S --> D[("Models<br/>filtered by company_id")]
    C -->|Inertia response| B
```

- **Business rules live in services** (`app/Services/`): `LeaveCalculator`, `PayslipCalculator`, `WorkPlanning`, `InvoiceGenerator`…
- **One database for every company.** `ResolveCompanyFromHost` finds the company from the subdomain (or from the sign-in when all share one address), `CurrentCompany` holds it, and the `BelongsToCompany` trait adds `company_id` to every query and every new row.
- **It fails closed.** Querying company data with no current company throws `NoCurrentCompany` instead of returning everyone's rows. Isolation tests check that one company gets a 404 on another's pages, files and exports.
- **Payroll rates are kept by year**, so an old month is computed with the rates of its own year.
- **The platform administration is separate**: its own accounts, table and guard; it sees counts, never a company's personal data, unless that company allows a support visit (read-only, time-limited, logged).

The main files are listed in [Project layout](#project-layout).

## Requirements

- PHP 8.2+ and Composer
- Node.js 18+ and npm
- MySQL (for example via XAMPP) or SQLite

## Setup

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate
```

Set the `DB_*` values in `.env` for your database, then:

```bash
php artisan migrate --seed
```

## Running locally

```bash
composer run dev     # Laravel server, queue worker and Vite together
```

Or run `php artisan serve` and `npm run dev` in two terminals, then open http://localhost:8000.

**The whole platform in one click (Windows, XAMPP):** double-click `start.bat` (`scripts/start.ps1`;
`-NoBrowser` skips the browser). It starts XAMPP's MySQL if needed, builds the public demo company the first
time (`demo:refresh`), then the queue worker, the scheduler (`schedule:work`: reminders, invoices, closed
accounts, nightly demo rebuild; output in `storage/logs/schedule.log`) and the app, and opens the public site
(http://localhost:8000) and the platform administration (http://admin.localhost:8000). Every company is on
http://{slug}.localhost:8000 and the public demo on http://demo.localhost:8000. For that run only it sets
`DB_HOST=::1` (XAMPP's MySQL over IPv6, when another MySQL holds 127.0.0.1:3306) and `MAIL_MAILER=log`
(sign-up links and other e-mails go to `storage/logs/laravel.log`, never to the real SMTP); `.env` is not
changed. It uses the committed `public/build/`, so no Vite. Closing the window stops the app, the queue worker
and the scheduler; MySQL keeps running.

http://localhost:8000 is the public site. Each company is on its own subdomain, for example http://atlas.localhost:8000 (browsers send any `*.localhost` to this machine), and the platform administration is on http://admin.localhost:8000. Create a platform administrator with `php artisan platform:admin`.

### Development accounts

Running `php artisan db:seed` creates these accounts in company #1 (its address is shown by `php artisan tinker --execute="echo App\Models\Company::find(1)->slug;"`) if they don't already exist:

| Role  | Email               | Password   |
|-------|---------------------|------------|
| admin | admin@example.com   | `password` |
| rh    | rh@example.com      | `password` |
| paie  | paie@example.com    | `password` |
| user  | test@example.com    | `password` |

These are for local development only. Never seed them in production.

### Demo data

`php artisan demo:reset` **erases the database** (and uploaded files) and loads a fictional company, *Atlas Distribution*: 27 people in 6 departments with managers, personal data, contracts (CDI, CDD ending soon, ANAPEC, stage, trial periods), document folders (some expiring), about a year of leave history (annual, recovery, sick leave with CNSS follow-up, unpaid, exceptional), attestations, a warehouse that works in two shifts and a few cases waiting for HR. Dates are relative to the day you run it. It refuses to run when `APP_ENV=production`. Every account uses the password `password`:

| Role | Email |
|------|-------|
| Administrateur | admin@atlas-demo.test |
| RH | rh@atlas-demo.test |
| Paie (read-only) | paie@atlas-demo.test |
| Manager | manager@atlas-demo.test |
| Employee | employe@atlas-demo.test |

Atlas is on `http://atlas.localhost:8000`. Around it, the demo platform (`DemoPlatformSeeder`) adds nine more companies (about 300 people in all) with a year of invoices and payments, so the platform administration has realistic numbers:

| Company | Space | Situation |
|---------|-------|-----------|
| Riad Conseil | `riad-conseil` | 7 people, yearly, grew during its year (a complement invoice) |
| Clinique Al Andalous | `clinique-andalous` | 18 people, monthly, two months unpaid: read-only space |
| Boulangeries Zitoun | `boulangeries-zitoun` | 10 people, nobody signed in for 40 days ("à risque") |
| Studio Nour | `studio-nour` | 3 people, signed up this month, welcome checklist open |
| Sahara Logistique | `sahara-logistique` | 80 people, monthly, a customer for a year, managers per department |
| Hôtel Mogador | `hotel-mogador` | 42 people, yearly, a complement for 4 joiners |
| École Les Orangers | `ecole-orangers` | 33 people, yearly, its year renews next month |
| Textile Souss | `textile-souss` | 61 people, suspended by the platform: its space shows "Espace suspendu" |
| Oasis Pharma | `oasis-pharma` | 24 people, monthly, a customer for 3 months |

Their Administrateur is `admin@{space}.test` (password `password`). The platform administration is on `http://admin.localhost:8000`: `admin@plateforme-demo.test` / `demo-plateforme`.

The religious holidays it adds for the current year are approximate. The `.test` addresses can't receive mail: actions that notify someone still work, the e-mail just fails quietly (the in-app notification is kept).

## Tests and checks

```bash
php artisan test           # Pest feature tests
vendor/bin/pint            # Format PHP (CI runs: vendor/bin/pint --test)
composer analyse           # PHP types, Larastan level 5 (CI runs it too)
npm run format             # Format frontend (CI runs: npm run format:check)
npm run lint               # ESLint with auto-fix (CI runs: npm run lint:check)
npm run types              # TypeScript type check
```

The GitHub `linter` workflow only checks; it fails if any of these report a problem.

The `security` workflow (each push, and every Monday) fails on a known vulnerability in the PHP or npm packages (`composer audit`, `npm audit`: moderate and above for what the app uses, high and above for development tools) and on a secret anywhere in the git history (Gitleaks, `.gitleaks.toml`).

### End-to-end tests (Playwright)

`tests/e2e/accessibility.spec.ts` checks every page against WCAG 2.1 A/AA with axe-core (`@axe-core/playwright`), as an employee, a manager, RH and the Administrateur, in light and dark mode; any violation fails the run with the element to fix. Keep it green when adding pages: add the new URL to the list in that file.


A real browser follows a leave request through the app: the employee asks, their
manager validates, HR accepts, and the employee is notified (`tests/e2e`). The
multi-company specs sign a new company up on the public site, confirm its e-mail,
import and invite its team and file a leave request (`signup.spec.ts`); check that
two companies never see each other's people, requests or records (`isolation.spec.ts`);
and drive the platform administration on `admin.localhost:8001`, including suspending
a company (`platform.spec.ts`).

```bash
npx playwright install chromium   # once: downloads the browser
npm run build                     # the tests use the built frontend
npm run test:e2e
```

The tests start their own server on port 8001 with `.env.e2e`: a throwaway SQLite
database (`database/e2e.sqlite`, rebuilt on every run from `E2eSeeder`: company #1,
company B and a platform administrator) and e-mails written to
`storage/logs/e2e-mail.log`, where the specs pick up verification and invitation links. Your development database is never touched. On failure,
screenshots and a trace are saved in `test-results/` (`npx playwright show-trace …`).
The GitHub `tests` workflow runs them in a separate `e2e` job.

## Project layout

| Path | Contents |
|------|----------|
| `config/conge.php` | Leave rules: yearly allowance, deductions, type limits, working days, holidays |
| `app/Enums/` | `LeaveType`, `LeaveStatus`, `Role`: the allowed values, with French labels |
| `app/Services/LeaveCalculator.php` | All day arithmetic: working days, allowance used and remaining |
| `app/Policies/DemandePolicy.php` | Who may view, create for others, edit, delete or accept/refuse requests |
| `app/Http/Requests/` | Validation: leave requests (dates, limits, overlaps) and admin user forms |
| `app/Http/Controllers/DemandesController.php` | Leave requests: listing, creation, approval |
| `app/Http/Controllers/AdminController.php` | Employee accounts (admin only) |
| `app/Http/Middleware/RoleMiddleware.php` | `role:admin` route guard |
| `resources/js/lib/leave.ts` | Frontend copy of the day-counting rules, for live feedback in forms |
| `resources/js/pages/` | Inertia pages (Dashboard, Demandes, Admin/Users, auth, settings) |
| `config/billing.php` | Prices, payment terms, read-only delay, closure delay, invoice issuer |
| `app/Support/CurrentCompany.php`, `app/Models/Concerns/BelongsToCompany.php` | The company being worked on, and the automatic `company_id` filter |
| `app/Support/CompanyHost.php`, `app/Http/Middleware/ResolveCompanyFromHost.php` | Which company a request is for: its subdomain, or the sign-in when they share one address |
| `app/Services/CompanySignUp.php` | Self sign-up: company, settings, first Administrateur |
| `app/Services/Subscription.php`, `InvoiceGenerator.php` | Billing cycle, renewal, invoice amounts |
| `app/Services/CompanyData.php` | A company's full export (ZIP) and deletion |
| `routes/api.php`, `app/Http/Controllers/Api/`, `resources/openapi/v1.json` | The read-only API for other programs, and its description; access in `AuthenticateApiKey`, keys in `ApiKey` |
| `routes/platform.php`, `app/Http/Controllers/Platform/` | Platform administration (`admin.{domain}`, or `/plateforme` on one address) |
| `tests/Feature/` | Tests for permissions, leave rules, admin safeguards and isolation between companies (`*IsolationTest`, `RouteIsolationAuditTest`) |
