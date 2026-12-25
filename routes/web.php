<?php

use App\Http\Controllers\AbsencePatternsController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceCorrectionController;
use App\Http\Controllers\AttendanceReportController;
use App\Http\Controllers\AttestationController;
use App\Http\Controllers\AttestationVerificationController;
use App\Http\Controllers\Auth\SignUpController;
use App\Http\Controllers\BenefitController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\CareerChangeController;
use App\Http\Controllers\CareersController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\CompanyClosureController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CoverageController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DelegationController;
use App\Http\Controllers\DemandeDocumentController;
use App\Http\Controllers\DemandesController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DepartureController;
use App\Http\Controllers\DisciplinaryController;
use App\Http\Controllers\DocumentSearchController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmploymentContractController;
use App\Http\Controllers\EquipmentController;
use App\Http\Controllers\ExpenseReportController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HrFileController;
use App\Http\Controllers\IndicatorsController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OccupationalHealthController;
use App\Http\Controllers\OrgChartController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollRatesController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProcessingRegisterController;
use App\Http\Controllers\PublicSiteController;
use App\Http\Controllers\RecruitmentController;
use App\Http\Controllers\RecruitmentPayController;
use App\Http\Controllers\ReviewCampaignController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SecurityPolicyController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SkillController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SupportAccessController;
use App\Http\Controllers\TaxReturnController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TrainingController;
use App\Http\Controllers\WorkScheduleController;
use App\Http\Controllers\WorkTeamController;
use Illuminate\Support\Facades\Route;

// The platform administration, on admin.{domain} (8.28): first, so its
// routes win on that host.
require __DIR__.'/platform.php';

// The company logo, shown on the sign-in pages too (not sensitive).
Route::get('/brand/logo', [CompanyController::class, 'logo'])->name('brand.logo');

// Installable app (PWA): manifest and home-screen icons from the company branding.
Route::get('/manifest.webmanifest', [AppManifestController::class, 'manifest'])->name('pwa.manifest');
Route::get('/app-icon/{variant}.png', [AppManifestController::class, 'icon'])->whereIn('variant', array_keys(AppManifestController::ICONS))->name('pwa.icon');

// Public careers page: published offers and applications (rate-limited).
Route::get('/carrieres', [CareersController::class, 'index'])->name('careers.index');
Route::get('/carrieres/{slug}', [CareersController::class, 'show'])->name('careers.show');
Route::post('/carrieres/{slug}', [CareersController::class, 'apply'])->middleware('throttle:5,10')->name('careers.apply');

// The QR code of an attestation: genuine or revoked, for whoever received the document.
Route::get('/verifier/{code}', AttestationVerificationController::class)
    ->where('code', '[A-Za-z0-9-]{1,40}')
    ->middleware('throttle:30,1')
    ->name('attestations.verify');

// Interface language (also on the sign-in pages: kept in the session until signed in).
Route::put('/locale', [LocaleController::class, 'update'])->name('locale.update');

// Calendar subscriptions (iCal) read by Outlook / Google Calendar: the secret token is the access.
Route::get('/calendrier/abonnement/{token}/{feed}.ics', [CalendarFeedController::class, 'feed'])
    ->where(['token' => '[A-Za-z0-9]{48}', 'feed' => 'me|team'])
    ->middleware('throttle:60,1')
    ->name('calendar.feed');

// How to connect a program (T7), for whoever writes it: open to everyone, on every address.
Route::get('/documentation-api', [ApiDocumentationController::class, 'page'])->name('api.docs');

// Bare domain: the public site (a company's subdomain: straight to the app).
Route::get('/', [PublicSiteController::class, 'home'])->name('home');
Route::get('/conditions', [PublicSiteController::class, 'terms'])->name('terms');
Route::get('/securite', [PublicSiteController::class, 'security'])->name('security');
Route::get('/contact', [PublicSiteController::class, 'contact'])->name('contact');
Route::post('/contact', [PublicSiteController::class, 'sendContact'])->middleware('throttle:5,10')->name('contact.send');
Route::get('/guides/{slug}', [PublicSiteController::class, 'guide'])->whereIn('slug', array_keys(PublicSiteController::GUIDES))->name('guides.show');
Route::get('/sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');

// The public demo (9.5), on its own subdomain: in as one of its people, read-only.
Route::get('/essayer/{profile}', [DemoController::class, 'enter'])
    ->whereIn('profile', array_keys(DemoController::PROFILES))
    ->middleware('throttle:30,1')
    ->name('demo.enter');

// A company signs itself up (bare domain), then its Admin is signed in on its subdomain.
Route::get('/creer-mon-espace', [SignUpController::class, 'create'])->name('signup');
Route::get('/creer-mon-espace/adresse', [SignUpController::class, 'check'])->middleware('throttle:60,1')->name('signup.check');
Route::post('/creer-mon-espace', [SignUpController::class, 'store'])->middleware('throttle:5,60')->name('signup.store');
Route::get('/bienvenue/{token}', [SignUpController::class, 'welcome'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('signup.welcome');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::redirect('/home', '/dashboard');

    // Leave requests. Who may edit or delete which request is decided by DemandePolicy.
    Route::get('/demandes', [DemandesController::class, 'index'])->name('demandes.index');
    Route::post('/demandes', [DemandesController::class, 'store'])->name('demandes.store');
    Route::put('/demandes/{demande}', [DemandesController::class, 'update'])->name('demandes.update');
    Route::delete('/demandes/{demande}', [DemandesController::class, 'destroy'])->name('demandes.destroy');
    Route::get('/demandes/{demande}/history', [DemandesController::class, 'history'])->name('demandes.history');
    Route::get('/demandes/calendrier/{user}', [DemandesController::class, 'calendar'])->name('demandes.calendar');

    // Supporting documents (certificates): access checked by DemandePolicy.
    Route::post('/demandes/{demande}/documents', [DemandeDocumentController::class, 'store'])->name('documents.store');
    Route::get('/documents/{document}', [DemandeDocumentController::class, 'show'])->name('documents.show');
    Route::delete('/documents/{document}', [DemandeDocumentController::class, 'destroy'])->name('documents.destroy');

    // Two-step approval: the employee's manager approves (then HR decides) or refuses.
    Route::get('/equipe', [TeamController::class, 'index'])->name('team');
    // A manager hands their approvals to someone for a period (HR can too, below).
    Route::post('/equipe/delegations', [DelegationController::class, 'store'])->name('delegations.store');
    Route::delete('/delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');
    Route::put('/demandes/{demande}/manager-approve', [DemandesController::class, 'managerApprove'])->name('demandes.manager-approve');
    Route::put('/demandes/{demande}/manager-refuse', [DemandesController::class, 'managerRefuse'])->name('demandes.manager-refuse');

    // Cancelling an accepted leave: the employee asks, an admin cancels or keeps it.
    Route::post('/demandes/{demande}/cancellation', [DemandesController::class, 'requestCancellation'])->name('demandes.request-cancellation');
    Route::put('/demandes/{demande}/cancel', [DemandesController::class, 'cancel'])->name('demandes.cancel');
    Route::put('/demandes/{demande}/keep', [DemandesController::class, 'keep'])->name('demandes.keep');

    // Sick leave: HR records when the CNSS dossier was filed.
    Route::put('/demandes/{demande}/cnss', [DemandesController::class, 'cnss'])->name('demandes.cnss');

    // Team calendar: who is off when (what each person sees is decided in the controller).
    Route::get('/calendrier', [CalendarController::class, 'index'])->name('calendar');

    // Data protection notice (accepted once), and the export of one's own data.
    Route::get('/protection-des-donnees', [PrivacyController::class, 'notice'])->name('privacy.notice');
    Route::post('/protection-des-donnees/accept', [PrivacyController::class, 'acknowledge'])->name('privacy.acknowledge');
    Route::get('/protection-des-donnees/export', [PrivacyController::class, 'exportOwn'])->name('privacy.export');

    // Org chart from the manager links (everyone; no personal data).
    Route::get('/organigramme', [OrgChartController::class, 'index'])->name('org-chart');

    // Attendance: clock in / out, own month, corrections (asked by the employee,
    // decided by their manager, the delegate or HR).
    // Planning of the week (7.10): everyone sees theirs and their colleagues', HR and managers change days.
    Route::get('/planning', [PlanningController::class, 'index'])->name('planning.index');
    Route::get('/planning/pdf', [PlanningController::class, 'pdf'])->name('planning.pdf');
    Route::post('/planning/changements', [PlanningController::class, 'store'])->name('planning.changes.store');
    Route::delete('/planning/changements/{change}', [PlanningController::class, 'destroy'])->name('planning.changes.destroy');

    Route::get('/pointage', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/pointage/arrivee', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
    Route::post('/pointage/depart', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
    Route::post('/pointage/corrections', [AttendanceController::class, 'requestCorrection'])->name('attendance.corrections.store');
    Route::get('/pointage/corrections', [AttendanceCorrectionController::class, 'index'])->name('attendance.corrections.index');
    Route::put('/pointage/corrections/{correction}/approve', [AttendanceCorrectionController::class, 'approve'])->name('attendance.corrections.approve');
    Route::put('/pointage/corrections/{correction}/refuse', [AttendanceCorrectionController::class, 'refuse'])->name('attendance.corrections.refuse');

    // Annual reviews: self-evaluation, manager evaluation, employee comment, HR closing.
    Route::get('/evaluations', [ReviewController::class, 'index'])->name('reviews.index');
    Route::get('/evaluations/{review}', [ReviewController::class, 'show'])->name('reviews.show');
    Route::put('/evaluations/{review}/self', [ReviewController::class, 'submitSelf'])->name('reviews.self');
    Route::put('/evaluations/{review}/manager', [ReviewController::class, 'submitManager'])->name('reviews.manager');
    Route::put('/evaluations/{review}/comment', [ReviewController::class, 'submitComment'])->name('reviews.comment');
    Route::put('/evaluations/{review}/close', [ReviewController::class, 'close'])->name('reviews.close');

    // Training (7.2): own sessions and skills; a manager sets their team's levels (checked in the controller).
    Route::get('/formations', [TrainingController::class, 'mine'])->name('trainings.mine');
    Route::put('/competences/{skill}/employes/{user}', [SkillController::class, 'assess'])->name('skills.assess');

    // Expense reports (7.3): the employee's own, and the manager's / HR's decision (checked on the report).
    Route::get('/notes-de-frais', [ExpenseReportController::class, 'index'])->name('expenses.index');
    Route::post('/notes-de-frais', [ExpenseReportController::class, 'store'])->name('expenses.store');
    Route::get('/notes-de-frais/{report}', [ExpenseReportController::class, 'show'])->name('expenses.show');
    Route::put('/notes-de-frais/{report}', [ExpenseReportController::class, 'update'])->name('expenses.update');
    Route::delete('/notes-de-frais/{report}', [ExpenseReportController::class, 'destroy'])->name('expenses.destroy');
    Route::post('/notes-de-frais/{report}/depenses', [ExpenseReportController::class, 'storeItem'])->name('expenses.items.store');
    Route::put('/notes-de-frais/{report}/envoyer', [ExpenseReportController::class, 'submit'])->name('expenses.submit');
    Route::put('/notes-de-frais/{report}/accepter', [ExpenseReportController::class, 'approve'])->name('expenses.approve');
    Route::put('/notes-de-frais/{report}/refuser', [ExpenseReportController::class, 'refuse'])->name('expenses.refuse');
    Route::delete('/depenses/{item}', [ExpenseReportController::class, 'destroyItem'])->name('expenses.items.destroy');
    Route::get('/depenses/{item}/justificatif', [ExpenseReportController::class, 'receipt'])->name('expenses.items.receipt');

    // Recruitment: HR, and hiring managers for their offers (checked in the controller).
    Route::get('/recrutement', [RecruitmentController::class, 'index'])->name('recruitment.index');
    Route::get('/recrutement/offres/nouvelle', [RecruitmentController::class, 'createOffer'])->name('recruitment.offers.create');
    Route::post('/recrutement/offres', [RecruitmentController::class, 'storeOffer'])->name('recruitment.offers.store');
    Route::get('/recrutement/offres/{offer}', [RecruitmentController::class, 'showOffer'])->name('recruitment.offers.show');
    Route::get('/recrutement/offres/{offer}/modifier', [RecruitmentController::class, 'editOffer'])->name('recruitment.offers.edit');
    Route::put('/recrutement/offres/{offer}', [RecruitmentController::class, 'updateOffer'])->name('recruitment.offers.update');
    Route::put('/recrutement/offres/{offer}/statut', [RecruitmentController::class, 'setStatus'])->name('recruitment.offers.status');
    Route::post('/recrutement/offres/{offer}/candidats', [RecruitmentController::class, 'storeCandidate'])->name('recruitment.candidates.store');
    Route::get('/recrutement/candidats/{candidate}', [RecruitmentController::class, 'showCandidate'])->name('recruitment.candidates.show');
    Route::get('/recrutement/candidats/{candidate}/cv', [RecruitmentController::class, 'cv'])->name('recruitment.candidates.cv');
    Route::put('/recrutement/candidats/{candidate}/etape', [RecruitmentController::class, 'moveStage'])->name('recruitment.candidates.stage');
    Route::post('/recrutement/candidats/{candidate}/entretiens', [RecruitmentController::class, 'storeInterview'])->name('recruitment.interviews.store');
    Route::put('/recrutement/entretiens/{interview}', [RecruitmentController::class, 'evaluateInterview'])->name('recruitment.interviews.evaluate');
    Route::post('/recrutement/candidats/{candidate}/embaucher', [RecruitmentController::class, 'hire'])->name('recruitment.candidates.hire');

    // User guide, by role (printable).
    Route::inertia('/aide', 'Help')->name('help');

    // A payslip PDF: HR / Paie / Admin, or its employee once the month is validated.
    Route::get('/bulletins/{payslip}/pdf', [PayrollRunController::class, 'pdf'])->name('payslips.pdf');
    // One's own yearly income summary (7.4), once the year is complete.
    Route::get('/recapitulatif-annuel/{year}/pdf', [TaxReturnController::class, 'ownSummary'])->whereNumber('year')->name('income-summary.own');

    // A document of an employee's folder: HR (incl. Paie) and the employee themself.
    Route::get('/employee-documents/{document}', [EmployeeDocumentController::class, 'show'])->name('employee-documents.show');

    // Attestations: the employee asks (Paramètres → Mes attestations), HR issues the PDF.
    Route::post('/attestations', [AttestationController::class, 'request'])->name('attestations.request');
    Route::get('/attestations/{attestation}/pdf', [AttestationController::class, 'pdf'])->name('attestations.pdf');

    // Arrival / departure checklists (7.1a): the task's owner, or HR, ticks it.
    Route::put('/checklist-tasks/{task}/toggle', [ChecklistController::class, 'toggle'])->name('checklist-tasks.toggle');
});

// HR pages. Admin, RH and Paie read them (Paie is read-only, for payroll).
Route::middleware(['auth', 'verified', 'role:admin,rh,paie'])->prefix('admin')->name('admin.')->group(function () {
    // HR overview: who is off, what waits for a decision, leave per department.
    Route::get('/overview', [OverviewController::class, 'index'])->name('overview');

    // Employee list and file: record + personal data (CIN, CNSS, RIB…).
    Route::get('/users', [AdminController::class, 'users'])->name('users.index');
    Route::get('/users/{user}', [EmployeeController::class, 'show'])->name('users.show');

    // Every employee's folder, searched (T5); a file replaced since.
    Route::get('/documents', [DocumentSearchController::class, 'index'])->name('documents.index');
    Route::get('/employee-document-versions/{version}', [EmployeeDocumentController::class, 'showVersion'])->name('employee-document-versions.show');

    // Monthly leave summary for payroll (page + Excel download).
    Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll.index');
    Route::get('/payroll/export', [PayrollController::class, 'export'])->name('payroll.export');

    // Attestation requests and issued attestations.
    Route::get('/attestations', [AttestationController::class, 'index'])->name('attestations.index');

    // Arrivals and departures (7.1): open checklists, departures, the template; departure PDFs.
    Route::get('/arrivees-departs', [ChecklistController::class, 'index'])->name('lifecycle.index');
    Route::get('/departures/{departure}/certificat', [DepartureController::class, 'certificate'])->name('departures.certificate');
    Route::get('/departures/{departure}/recu', [DepartureController::class, 'receipt'])->name('departures.receipt');

    // Expense reports (7.3): follow-up, and those paid back outside payroll.
    Route::get('/notes-de-frais', [ExpenseReportController::class, 'manage'])->name('expenses.manage');
    Route::put('/notes-de-frais/{report}/rembourser', [ExpenseReportController::class, 'payOutside'])->name('expenses.pay-outside');

    // Training plan, a session's participants and the skills matrix (7.2).
    Route::get('/formations', [TrainingController::class, 'index'])->name('trainings.index');
    Route::get('/formations/sessions/{session}', [TrainingController::class, 'showSession'])->name('training-sessions.show');
    Route::get('/competences', [SkillController::class, 'index'])->name('skills.index');

    // HR indicators and the year-end report (Excel).
    Route::get('/indicators', [IndicatorsController::class, 'index'])->name('indicators.index');
    Route::get('/indicators/export', [IndicatorsController::class, 'export'])->name('indicators.export');

    // Monthly payroll: Paie prepares (also RH / Admin); validation is checked in the controller.
    Route::get('/payslips', [PayrollRunController::class, 'index'])->name('payslips.index');
    Route::post('/payslips/prepare', [PayrollRunController::class, 'prepare'])->name('payslips.prepare');
    Route::put('/payroll-runs/{run}/recalculate', [PayrollRunController::class, 'recalculate'])->name('payroll-runs.recalculate');
    Route::put('/payroll-runs/{run}/submit', [PayrollRunController::class, 'submit'])->name('payroll-runs.submit');
    Route::put('/payroll-runs/{run}/reopen', [PayrollRunController::class, 'reopen'])->name('payroll-runs.reopen');
    Route::put('/payroll-runs/{run}/lock', [PayrollRunController::class, 'lock'])->name('payroll-runs.lock');
    Route::put('/payslips/{payslip}/inputs', [PayrollRunController::class, 'updateInputs'])->name('payslips.inputs');
    Route::get('/payroll-runs/{run}/journal', [PayrollRunController::class, 'journal'])->name('payroll-runs.journal');
    Route::get('/payroll-runs/{run}/cnss', [PayrollRunController::class, 'cnssFile'])->name('payroll-runs.cnss');

    // Shifts, cycles and teams (7.10): Paie reads them.
    Route::get('/horaires', [WorkScheduleController::class, 'index'])->name('work-schedules.index');

    // Retirement and health plans (7.8), loans and advances (7.9): Paie reads them.
    Route::get('/retraite-mutuelle', [BenefitController::class, 'index'])->name('benefits.index');
    Route::get('/prets', [LoanController::class, 'index'])->name('loans.index');

    // Yearly tax return on salaries (7.4, état 9421).
    Route::get('/declaration-ir', [TaxReturnController::class, 'index'])->name('tax-return.index');
    Route::put('/declaration-ir/{year}', [TaxReturnController::class, 'update'])->whereNumber('year')->name('tax-return.update');
    Route::get('/declaration-ir/{year}/excel', [TaxReturnController::class, 'xlsx'])->whereNumber('year')->name('tax-return.xlsx');
    Route::get('/declaration-ir/{year}/xml', [TaxReturnController::class, 'xml'])->whereNumber('year')->name('tax-return.xml');
    Route::get('/declaration-ir/{year}/employes/{user}/pdf', [TaxReturnController::class, 'summary'])->whereNumber('year')->name('tax-return.summary');

    // Annual review campaigns (progress, recommendations).
    Route::get('/reviews', [ReviewCampaignController::class, 'index'])->name('reviews.index');

    // Attendance report per month (Excel export).
    Route::get('/attendance', [AttendanceReportController::class, 'index'])->name('attendance.index');
    Route::get('/attendance/export', [AttendanceReportController::class, 'export'])->name('attendance.export');
    Route::get('/indicators/export-pdf', [IndicatorsController::class, 'exportPdf'])->name('indicators.export-pdf');
});

// Data protection register, access log and retention: Administrateur only.
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin/privacy')->name('admin.privacy.')->group(function () {
    Route::get('/', [PrivacyController::class, 'register'])->name('register');
    Route::get('/log', [PrivacyController::class, 'log'])->name('log');
    Route::get('/log/export', [PrivacyController::class, 'exportLog'])->name('log.export');
    Route::post('/retention', [PrivacyController::class, 'applyRetention'])->name('retention');
    Route::put('/durees', [PrivacyController::class, 'updateRetention'])->name('periods');
    Route::put('/demarches', [PrivacyController::class, 'updateSteps'])->name('steps');
    // Register of processing activities (T4).
    Route::get('/registre', [ProcessingRegisterController::class, 'index'])->name('activities');
    Route::post('/registre', [ProcessingRegisterController::class, 'store'])->name('activities.store');
    Route::get('/registre/pdf', [ProcessingRegisterController::class, 'pdf'])->name('activities.pdf');
    Route::get('/registre/excel', [ProcessingRegisterController::class, 'excel'])->name('activities.excel');
    Route::put('/registre/{activity}', [ProcessingRegisterController::class, 'update'])->name('activities.update');
    Route::delete('/registre/{activity}', [ProcessingRegisterController::class, 'destroy'])->name('activities.destroy');
    // The platform's support may look at the space, read-only, for a few days (8.32).
    Route::post('/support', [SupportAccessController::class, 'allow'])->name('support.allow');
    Route::delete('/support', [SupportAccessController::class, 'revoke'])->name('support.revoke');
});

// A platform admin's support visit (8.32): the one-time link from admin.{domain}, and leaving.
Route::get('/support/{token}', [SupportAccessController::class, 'start'])->middleware('throttle:10,1')->name('support.start');
Route::post('/support/quitter', [SupportAccessController::class, 'exit'])->middleware('auth')->name('support.exit');

// Payroll rates (CNSS, AMO, IR…) of the company: Administrateur only.
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin/payroll-rates')->name('admin.payroll-rates.')->group(function () {
    Route::get('/', [PayrollRatesController::class, 'edit'])->name('edit');
    Route::put('/', [PayrollRatesController::class, 'update'])->name('update');
});

// The company's sign-in rules (passwords, lock, two-step sign-in): Administrateur only.
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin/securite')->name('admin.security.')->group(function () {
    Route::get('/', [SecurityPolicyController::class, 'edit'])->name('edit');
    Route::put('/', [SecurityPolicyController::class, 'update'])->name('update');
});

// The programs connected to the company's space (T7) and their keys: Administrateur only.
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin/api')->name('admin.api.')->group(function () {
    Route::get('/', [ApiKeyController::class, 'index'])->name('index');
    Route::post('/', [ApiKeyController::class, 'store'])->name('store');
    Route::put('/{key}', [ApiKeyController::class, 'update'])->name('update');
    Route::delete('/{key}', [ApiKeyController::class, 'destroy'])->name('destroy');
});

// The company's subscription (plan, cycle, next invoices): Administrateur only.
Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin/abonnement')->name('admin.subscription.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'show'])->name('show');
    Route::put('/formule', [SubscriptionController::class, 'updateCycle'])->name('cycle');
    Route::get('/factures/{invoice}', [SubscriptionController::class, 'invoice'])->name('invoice');
    // Leaving (8.36): all the data as a ZIP; closing the account, or cancelling it.
    Route::get('/export', [CompanyClosureController::class, 'export'])->name('export');
    Route::post('/fermeture', [CompanyClosureController::class, 'close'])->name('closure.store');
    Route::delete('/fermeture', [CompanyClosureController::class, 'cancel'])->name('closure.destroy');
});

// HR changes: Admin and RH only. Which accounts RH may change is checked in
// AdminController (RH handles plain employees; only Admin gives roles).
Route::middleware(['auth', 'verified', 'role:admin,rh'])->prefix('admin')->name('admin.')->group(function () {
    // The new company's welcome checklist on the dashboard: hide it for everyone.
    Route::post('/premiers-pas/masquer', [DashboardController::class, 'dismissSetup'])->name('setup.dismiss');

    // Absence patterns (10.2): Bradford factor per employee, each view logged.
    Route::get('/absences-repetees', [AbsencePatternsController::class, 'index'])->name('absence-patterns.index');

    // Team coverage (10.3): heatmap over 3 months and the company's threshold.
    Route::get('/couverture', [CoverageController::class, 'index'])->name('coverage.index');
    Route::put('/couverture/seuil', [CoverageController::class, 'updateThreshold'])->name('coverage.threshold');
    Route::get('/recrutement-remuneration', [RecruitmentPayController::class, 'index'])->name('recruitment-pay.index');

    Route::post('/users', [AdminController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [AdminController::class, 'update'])->name('users.update');
    Route::put('/users/{user}/reset-password', [AdminController::class, 'resetPassword'])->name('users.reset-password');
    Route::delete('/users/{user}/two-factor', [AdminController::class, 'resetTwoFactor'])->name('users.two-factor.reset');
    Route::put('/users/{user}/deactivate', [AdminController::class, 'deactivate'])->name('users.deactivate');
    Route::put('/users/{user}/reactivate', [AdminController::class, 'reactivate'])->name('users.reactivate');
    Route::put('/users/{user}/personal-data', [EmployeeController::class, 'updateProfile'])->name('users.personal-data');

    // Employee document folder (contract, CIN copy, diplomas…).
    Route::post('/users/{user}/documents', [EmployeeDocumentController::class, 'store'])->name('users.documents.store');
    Route::put('/employee-documents/{document}', [EmployeeDocumentController::class, 'update'])->name('employee-documents.update');
    Route::post('/employee-documents/{document}/versions', [EmployeeDocumentController::class, 'replace'])->name('employee-documents.replace');
    Route::delete('/employee-document-versions/{version}', [EmployeeDocumentController::class, 'destroyVersion'])->name('employee-document-versions.destroy');
    Route::delete('/employee-documents/{document}', [EmployeeDocumentController::class, 'destroy'])->name('employee-documents.destroy');

    // Employment contracts (history: CDD, renewal, CDI…).
    Route::post('/users/{user}/contracts', [EmploymentContractController::class, 'store'])->name('users.contracts.store');
    Route::put('/contracts/{contract}', [EmploymentContractController::class, 'update'])->name('contracts.update');
    Route::delete('/contracts/{contract}', [EmploymentContractController::class, 'destroy'])->name('contracts.destroy');

    // Career history: promotions, raises, transfers (only the latest can be removed).
    Route::post('/users/{user}/career-changes', [CareerChangeController::class, 'store'])->name('users.career-changes.store');
    Route::delete('/career-changes/{change}', [CareerChangeController::class, 'destroy'])->name('career-changes.destroy');

    // Import employees from Excel (template, check, import), then invite them.
    Route::get('/import', [EmployeeImportController::class, 'index'])->name('import.index');
    Route::get('/import/modele', [EmployeeImportController::class, 'template'])->name('import.template');
    Route::post('/import', [EmployeeImportController::class, 'upload'])->name('import.upload');
    Route::get('/import/{token}/rejets', [EmployeeImportController::class, 'rejects'])->name('import.rejects');
    Route::get('/import/historique/{run}/rejets', [EmployeeImportController::class, 'pastRejects'])->name('import.history.rejects');
    Route::post('/import/{token}/confirm', [EmployeeImportController::class, 'confirm'])->name('import.confirm');
    Route::post('/users/invite', [EmployeeImportController::class, 'invite'])->name('users.invite');

    // HR sets a manager's delegation (sudden absence…).
    Route::post('/users/{user}/delegations', [DelegationController::class, 'storeFor'])->name('users.delegations.store');

    // Export of an employee's data on request (right of access).
    Route::get('/users/{user}/data-export', [PrivacyController::class, 'exportFor'])->name('users.data-export');

    // Issuing, refusing or revoking attestations (never one's own).
    Route::post('/users/{user}/attestations', [AttestationController::class, 'storeForEmployee'])->name('users.attestations.store');
    Route::put('/attestations/{attestation}/issue', [AttestationController::class, 'issue'])->name('attestations.issue');
    Route::put('/attestations/{attestation}/refuse', [AttestationController::class, 'refuse'])->name('attestations.refuse');
    Route::put('/attestations/{attestation}/revoke', [AttestationController::class, 'revoke'])->name('attestations.revoke');

    // Checklist template and an employee's checklists (7.1a).
    Route::post('/checklist-template', [ChecklistController::class, 'storeItem'])->name('checklist-template.store');
    Route::put('/checklist-template/{item}', [ChecklistController::class, 'updateItem'])->name('checklist-template.update');
    Route::delete('/checklist-template/{item}', [ChecklistController::class, 'destroyItem'])->name('checklist-template.destroy');
    Route::post('/users/{user}/checklists', [ChecklistController::class, 'start'])->name('users.checklists.store');
    Route::delete('/checklists/{checklist}', [ChecklistController::class, 'destroy'])->name('checklists.destroy');

    // Departures and the final settlement (7.1b).
    Route::post('/users/{user}/departure', [DepartureController::class, 'store'])->name('users.departure.store');
    Route::put('/departures/{departure}', [DepartureController::class, 'update'])->name('departures.update');
    Route::put('/departures/{departure}/settlement', [DepartureController::class, 'updateSettlement'])->name('departures.settlement');
    Route::put('/departures/{departure}/recalculate', [DepartureController::class, 'recalculate'])->name('departures.recalculate');
    Route::put('/departures/{departure}/lock', [DepartureController::class, 'lock'])->name('departures.lock');
    Route::put('/departures/{departure}/unlock', [DepartureController::class, 'unlock'])->name('departures.unlock');
    Route::delete('/departures/{departure}', [DepartureController::class, 'destroy'])->name('departures.destroy');

    // Training (7.2): plan, sessions, participants, attendance, OFPPT / CSF refunds; skills.
    Route::post('/formations', [TrainingController::class, 'store'])->name('trainings.store');
    Route::put('/formations/{training}', [TrainingController::class, 'update'])->name('trainings.update');
    Route::delete('/formations/{training}', [TrainingController::class, 'destroy'])->name('trainings.destroy');
    Route::post('/formations/{training}/sessions', [TrainingController::class, 'storeSession'])->name('training-sessions.store');
    Route::put('/formations/sessions/{session}', [TrainingController::class, 'updateSession'])->name('training-sessions.update');
    Route::delete('/formations/sessions/{session}', [TrainingController::class, 'destroySession'])->name('training-sessions.destroy');
    Route::put('/formations/sessions/{session}/participants', [TrainingController::class, 'updateParticipants'])->name('training-sessions.participants');
    Route::put('/formations/sessions/{session}/presence', [TrainingController::class, 'updateAttendance'])->name('training-sessions.attendance');
    Route::put('/formations/sessions/{session}/remboursement', [TrainingController::class, 'updateRefund'])->name('training-sessions.refund');
    Route::put('/reviews/{review}/formation', [TrainingController::class, 'assignNeed'])->name('reviews.training');
    Route::post('/competences', [SkillController::class, 'store'])->name('skills.store');
    Route::put('/competences/{skill}', [SkillController::class, 'update'])->name('skills.update');
    Route::delete('/competences/{skill}', [SkillController::class, 'destroy'])->name('skills.destroy');

    // Disciplinary records (7.5): each case is checked again (RH: plain employees only, nobody their own).
    Route::get('/disciplinaire', [DisciplinaryController::class, 'index'])->name('discipline.index');
    Route::post('/disciplinaire', [DisciplinaryController::class, 'store'])->name('discipline.store');
    Route::get('/disciplinaire/{case}', [DisciplinaryController::class, 'show'])->name('discipline.show');
    Route::put('/disciplinaire/{case}', [DisciplinaryController::class, 'update'])->name('discipline.update');
    Route::delete('/disciplinaire/{case}', [DisciplinaryController::class, 'destroy'])->name('discipline.destroy');
    Route::put('/disciplinaire/{case}/convocation', [DisciplinaryController::class, 'convoke'])->name('discipline.convoke');
    Route::put('/disciplinaire/{case}/entretien', [DisciplinaryController::class, 'hear'])->name('discipline.hear');
    Route::put('/disciplinaire/{case}/decision', [DisciplinaryController::class, 'decide'])->name('discipline.decide');
    Route::put('/disciplinaire/{case}/remise', [DisciplinaryController::class, 'notify'])->name('discipline.notify');
    Route::put('/disciplinaire/{case}/clore', [DisciplinaryController::class, 'close'])->name('discipline.close');
    Route::get('/disciplinaire/{case}/convocation', [DisciplinaryController::class, 'convocationPdf'])->name('discipline.convocation-pdf');
    Route::get('/disciplinaire/{case}/proces-verbal', [DisciplinaryController::class, 'minutesPdf'])->name('discipline.minutes-pdf');
    Route::get('/disciplinaire/{case}/decision', [DisciplinaryController::class, 'decisionPdf'])->name('discipline.decision-pdf');
    Route::post('/disciplinaire/{case}/fichiers', [HrFileController::class, 'storeForCase'])->name('discipline.files.store');

    // Equipment (7.6): items, handovers and returns, papers to sign.
    Route::get('/materiel', [EquipmentController::class, 'index'])->name('equipment.index');
    Route::post('/materiel', [EquipmentController::class, 'store'])->name('equipment.store');
    Route::post('/materiel/remises', [EquipmentController::class, 'handOver'])->name('equipment.hand-over');
    Route::delete('/materiel/remises/{handover}', [EquipmentController::class, 'destroyHandover'])->name('equipment.handovers.destroy');
    Route::get('/materiel/remises/{handover}/bon', [EquipmentController::class, 'handoverPdf'])->name('equipment.handover-pdf');
    Route::get('/materiel/remises/{handover}/restitution', [EquipmentController::class, 'returnPdf'])->name('equipment.return-pdf');
    Route::post('/materiel/remises/{handover}/fichiers', [HrFileController::class, 'storeForHandover'])->name('equipment.files.store');
    Route::put('/materiel/affectations/{assignment}/retour', [EquipmentController::class, 'takeBack'])->name('equipment.take-back');
    Route::put('/materiel/{item}', [EquipmentController::class, 'update'])->name('equipment.update');
    Route::delete('/materiel/{item}', [EquipmentController::class, 'destroy'])->name('equipment.destroy');
    Route::put('/materiel/{item}/sortir', [EquipmentController::class, 'retire'])->name('equipment.retire');
    Route::put('/materiel/{item}/remettre', [EquipmentController::class, 'restore'])->name('equipment.restore');

    // Occupational health (7.7): medical visits and workplace accidents (nobody their own).
    Route::get('/sante-travail', [OccupationalHealthController::class, 'index'])->name('health.index');
    Route::post('/visites-medicales', [OccupationalHealthController::class, 'storeVisit'])->name('medical-visits.store');
    Route::put('/visites-medicales/{visit}', [OccupationalHealthController::class, 'updateVisit'])->name('medical-visits.update');
    Route::delete('/visites-medicales/{visit}', [OccupationalHealthController::class, 'destroyVisit'])->name('medical-visits.destroy');
    Route::post('/visites-medicales/{visit}/fichiers', [HrFileController::class, 'storeForVisit'])->name('medical-visits.files.store');
    Route::post('/accidents-travail', [OccupationalHealthController::class, 'storeAccident'])->name('work-accidents.store');
    Route::put('/accidents-travail/{accident}', [OccupationalHealthController::class, 'updateAccident'])->name('work-accidents.update');
    Route::delete('/accidents-travail/{accident}', [OccupationalHealthController::class, 'destroyAccident'])->name('work-accidents.destroy');
    Route::post('/accidents-travail/{accident}/fichiers', [HrFileController::class, 'storeForAccident'])->name('work-accidents.files.store');

    // Files attached to any of the above.
    Route::get('/fichiers-rh/{file}', [HrFileController::class, 'show'])->name('hr-files.show');
    Route::delete('/fichiers-rh/{file}', [HrFileController::class, 'destroy'])->name('hr-files.destroy');

    // Shift planning (7.10): shifts, cycles, teams with their members and the cycle they follow.
    Route::post('/horaires', [WorkScheduleController::class, 'storeShift'])->name('work-shifts.store');
    Route::put('/horaires/{shift}', [WorkScheduleController::class, 'updateShift'])->name('work-shifts.update');
    Route::delete('/horaires/{shift}', [WorkScheduleController::class, 'destroyShift'])->name('work-shifts.destroy');
    Route::post('/cycles', [WorkScheduleController::class, 'storeCycle'])->name('work-cycles.store');
    Route::post('/cycles/modeles', [WorkScheduleController::class, 'storeModel'])->name('work-cycles.model');
    Route::put('/cycles/{cycle}', [WorkScheduleController::class, 'updateCycle'])->name('work-cycles.update');
    Route::delete('/cycles/{cycle}', [WorkScheduleController::class, 'destroyCycle'])->name('work-cycles.destroy');
    Route::post('/equipes', [WorkTeamController::class, 'store'])->name('work-teams.store');
    Route::put('/equipes/{team}', [WorkTeamController::class, 'update'])->name('work-teams.update');
    Route::delete('/equipes/{team}', [WorkTeamController::class, 'destroy'])->name('work-teams.destroy');
    Route::post('/equipes/{team}/membres', [WorkTeamController::class, 'join'])->name('work-teams.join');
    Route::delete('/equipes/membres/{member}', [WorkTeamController::class, 'leave'])->name('work-teams.leave');
    Route::post('/periodes', [WorkTeamController::class, 'assign'])->name('work-periods.store');
    Route::delete('/periodes/{period}', [WorkTeamController::class, 'stop'])->name('work-periods.destroy');

    // Retirement and health plans (7.8) and their members (nobody their own membership).
    Route::post('/retraite-mutuelle', [BenefitController::class, 'store'])->name('benefits.store');
    Route::put('/retraite-mutuelle/{plan}', [BenefitController::class, 'update'])->name('benefits.update');
    Route::put('/retraite-mutuelle/{plan}/fin', [BenefitController::class, 'end'])->name('benefits.end');
    Route::delete('/retraite-mutuelle/{plan}', [BenefitController::class, 'destroy'])->name('benefits.destroy');
    Route::post('/retraite-mutuelle/{plan}/adhesions', [BenefitController::class, 'join'])->name('benefits.join');
    Route::put('/adhesions/{membership}', [BenefitController::class, 'updateMembership'])->name('benefit-memberships.update');
    Route::delete('/adhesions/{membership}', [BenefitController::class, 'destroyMembership'])->name('benefit-memberships.destroy');

    // Loans and salary advances (7.9), nobody their own.
    Route::post('/prets', [LoanController::class, 'store'])->name('loans.store');
    Route::put('/prets/{loan}', [LoanController::class, 'update'])->name('loans.update');
    Route::delete('/prets/{loan}', [LoanController::class, 'destroy'])->name('loans.destroy');
    Route::post('/prets/{loan}/remboursements', [LoanController::class, 'storePayment'])->name('loans.payments.store');
    Route::delete('/prets/remboursements/{payment}', [LoanController::class, 'destroyPayment'])->name('loans.payments.destroy');

    // Expense categories and their ceilings (7.3).
    Route::post('/categories-de-frais', [ExpenseReportController::class, 'storeCategory'])->name('expense-categories.store');
    Route::put('/categories-de-frais/{category}', [ExpenseReportController::class, 'updateCategory'])->name('expense-categories.update');
    Route::delete('/categories-de-frais/{category}', [ExpenseReportController::class, 'destroyCategory'])->name('expense-categories.destroy');

    // Company details printed on attestations.
    Route::get('/company', [CompanyController::class, 'edit'])->name('company.edit');
    Route::put('/company', [CompanyController::class, 'update'])->name('company.update');
    Route::post('/company/logo', [CompanyController::class, 'uploadLogo'])->name('company.logo.store');
    Route::delete('/company/logo', [CompanyController::class, 'deleteLogo'])->name('company.logo.destroy');

    // Opening / closing review campaigns, declining a recommendation.
    Route::post('/reviews', [ReviewCampaignController::class, 'store'])->name('reviews.store');
    Route::put('/review-campaigns/{campaign}/close', [ReviewCampaignController::class, 'closeCampaign'])->name('review-campaigns.close');
    Route::put('/reviews/{review}/decline', [ReviewCampaignController::class, 'declineRecommendation'])->name('reviews.decline');

    // Company schedule and the day attendance tracking starts.
    Route::put('/attendance/schedule', [AttendanceReportController::class, 'updateSchedule'])->name('attendance.schedule');

    // Public holidays (not counted as leave days).
    Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays.index');
    Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
    Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])->name('holidays.update');
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');

    // Sites (head office, warehouse…): employees and local holidays.
    Route::get('/sites', [SiteController::class, 'index'])->name('sites.index');
    Route::post('/sites', [SiteController::class, 'store'])->name('sites.store');
    Route::put('/sites/{site}', [SiteController::class, 'update'])->name('sites.update');
    Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');

    // Departments employees are attached to.
    Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
    Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
    Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/mark-as-read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
