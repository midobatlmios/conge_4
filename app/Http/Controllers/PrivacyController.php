<?php

namespace App\Http\Controllers;

use App\Enums\DocumentCategory;
use App\Models\CompanySetting;
use App\Models\EmployeeDocument;
use App\Models\PersonalDataAccess;
use App\Models\PrivacyAcceptance;
use App\Models\PrivacyNotice;
use App\Models\User;
use App\Services\AuditChain;
use App\Services\AuditLogWorkbook;
use App\Services\DataRetention;
use App\Services\PersonalDataExport;
use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\RetentionRules;
use App\Support\SupportSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Personal data protection (loi 09-08 / CNDP): the information notice every
 * employee accepts once, the export of one's data, and for the
 * Administrateur the register, the access log and the retention.
 */
class PrivacyController extends Controller
{
    private const PERIODS = ['medical_certificates_years' => 'certificats', 'personal_data_years' => 'dossier', 'anonymize_after_years' => 'anonymisation', 'candidates_years' => 'candidatures'];

    /** The information notice (art. 5), and the export of one's own data. */
    public function notice(Request $request, PrivacyNotices $notices, CurrentCompany $current): Response
    {
        $notice = $notices->current($current->get());
        $accepted = $request->user()->hasAcceptedNotice($current->get());

        return Inertia::render('Privacy', [
            'notice' => ['number' => $notice->number, 'content' => $notice->content],
            'acknowledgedAt' => $accepted ? $request->user()->privacy_acknowledged_at?->toIso8601String() : null,
            // They accepted an older version: say why it is back.
            'changed' => ! $accepted && $request->user()->privacy_acknowledged_at !== null,
        ]);
    }

    public function acknowledge(Request $request, PrivacyNotices $notices, CurrentCompany $current): RedirectResponse
    {
        $notice = $notices->current($current->get());
        // It changed while they were reading: what they accept is what they saw.
        if ($request->filled('number') && $request->integer('number') < $current->get()->privacy_notice_required) {
            return redirect()->route('privacy.notice')->with('error', 'La notice vient de changer : merci de lire la nouvelle version.');
        }
        $request->user()->forceFill(['privacy_acknowledged_at' => now(), 'privacy_notice_number' => $notice->number])->save();

        return redirect()->intended(route('dashboard'))->with('success', 'Merci, votre prise de connaissance est enregistrée.');
    }

    /** Right of access: the employee downloads everything the app holds about them. */
    public function exportOwn(Request $request, PersonalDataExport $export): BinaryFileResponse
    {
        abort_if(SupportSession::active(), 403);

        return $this->download($request->user(), $export);
    }

    /** HR exports an employee's data when they ask for it (role:admin,rh). */
    public function exportFor(Request $request, User $user, PersonalDataExport $export): BinaryFileResponse
    {
        // As for the company's export: a support visit reads pages, it takes no file away.
        abort_if(SupportSession::active(), 403);
        PersonalDataAccess::record($request->user(), $user, 'export');

        return $this->download($user, $export, byHr: true);
    }

    /** The processing register and the data for the CNDP declaration (role:admin). */
    public function register(DataRetention $retention, PrivacyNotices $notices, CurrentCompany $current): Response
    {
        $company = $current->get();
        $notices->current($company);
        $settings = CompanySetting::current();
        $accepted = PrivacyAcceptance::query()->selectRaw('notice_number, count(*) as people')->groupBy('notice_number')->pluck('people', 'notice_number');
        $employees = User::whereNull('anonymized_at')->whereNull('deactivated_at');
        $due = $retention->due();

        return Inertia::render('Admin/Privacy', [
            'cndpNumber' => $settings->cndp_number,
            'contact' => $settings->privacy_contact ?: $settings->email,
            'retention' => RetentionRules::all(),
            'limits' => RetentionRules::LIMITS,
            'documentPeriods' => (object) RetentionRules::documents(),
            'documentTypes' => DocumentCategory::options(),
            'steps' => [
                'authorization_on' => $company->cndp_steps['authorization_on'] ?? null,
                'transfer_on' => $company->cndp_steps['transfer_on'] ?? null,
                'hosting' => $company->hosting(),
            ],
            'hostings' => PrivacyNotices::HOSTING,
            'versions' => PrivacyNotice::query()->latest('number')->get()->map(fn (PrivacyNotice $n) => [
                'number' => $n->number, 'at' => $n->created_at->toIso8601String(), 'must_accept' => $n->must_accept, 'accepted' => (int) ($accepted[$n->number] ?? 0), 'content' => $n->content,
            ]),
            'acknowledged' => (clone $employees)->whereNotNull('privacy_acknowledged_at')->where('privacy_notice_number', '>=', $company->privacy_notice_required)->count(),
            'employees' => $employees->count(),
            'notAcknowledged' => User::active()->noticeNotAccepted()->orderBy('name')->pluck('name'),
            'due' => [
                'certificates' => $due['certificates']->map(fn ($certificate) => [
                    'name' => $certificate->demande->user?->name,
                    'leave' => $certificate->demande->date_debut,
                ])->values(),
                'documents' => $due['documents']->map(fn (EmployeeDocument $document) => ['id' => $document->id, 'label' => $document->label(), 'name' => $document->user->name, 'left' => $document->user->deactivated_at->toDateString()])->values(),
                'personal' => $due['personal']->map(fn (User $user) => ['name' => $user->name, 'left' => $user->deactivated_at->toDateString()])->values(),
                'anonymize' => $due['anonymize']->map(fn (User $user) => ['name' => $user->name, 'left' => $user->deactivated_at?->toDateString(), 'again' => $user->anonymized_at !== null])->values(),
                'candidates' => $due['candidates']->count(),
            ],
            // The platform's support (8.32): allowed until, and its last visits.
            'supportAccess' => [
                'until' => ($company = app(CurrentCompany::class)->get())->allowsSupportAccess() ? $company->support_access_until->toIso8601String() : null,
                'days' => SupportAccessController::DAYS,
                'visits' => PersonalDataAccess::query()
                    ->whereIn('action', ['support_start', 'support_end', 'support_allow', 'support_revoke'])
                    ->latest('created_at')->latest('id')->limit(6)->get()
                    ->map(fn (PersonalDataAccess $access) => [
                        'id' => $access->id,
                        'at' => $access->created_at->toIso8601String(),
                        'action' => PersonalDataAccess::ACTIONS[$access->action],
                        'detail' => $access->detail,
                    ]),
            ],
        ]);
    }

    /** Who viewed or changed whose personal data, and whether the log holds (role:admin; read-only). */
    public function log(Request $request, AuditChain $chain, CurrentCompany $current): Response
    {
        $filters = $this->logFilters($request);

        $entries = $this->logEntries($filters)
            ->paginate(50)
            ->withQueryString()
            ->through(fn (PersonalDataAccess $access) => [
                'id' => $access->id,
                'number' => $access->number,
                'at' => $access->created_at->toIso8601String(),
                'actor' => $access->actorName(),
                'subject' => $access->subjectName(),
                // A deleted account has no page to open.
                'subject_id' => $access->subject?->id,
                'action' => $access->actionLabel(),
                'detail' => $access->detail,
                'ip' => $access->ip,
            ]);

        return Inertia::render('Admin/PrivacyLog', [
            'entries' => $entries,
            'actions' => PersonalDataAccess::ACTIONS,
            'people' => User::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            // Reads the whole log: after the page is shown.
            'check' => Inertia::defer(function () use ($chain, $current) {
                $check = $chain->check($current->idOrFail());

                return [
                    'intact' => $check->intact(),
                    'count' => $check->count,
                    'reason' => $check->reason,
                    'brokenNumber' => $check->brokenNumber,
                    'brokenAt' => $check->brokenAt === null ? null : Carbon::parse($check->brokenAt, 'UTC')->toIso8601String(),
                    'sealedCount' => $check->sealedCount,
                    'startedAt' => $check->startedAt === null ? null : Carbon::parse($check->startedAt, 'UTC')->toIso8601String(),
                ];
            }),
        ]);
    }

    /** The log as Excel, same filters, with the check's result (role:admin). */
    public function exportLog(Request $request, AuditChain $chain, CurrentCompany $current, AuditLogWorkbook $workbook): BinaryFileResponse|RedirectResponse
    {
        // As for the full export: a support visit reads pages, it takes no file away.
        abort_if(SupportSession::active(), 403);
        $filters = $this->logFilters($request);

        if ($this->logEntries($filters)->count() >= AuditLogWorkbook::MAX_ROWS) {
            return redirect()->route('admin.privacy.log', array_filter($filters))
                ->with('error', 'Trop d\'entrées pour un seul fichier ('.number_format(AuditLogWorkbook::MAX_ROWS, 0, ',', ' ').' au plus) : choisissez une période plus courte.');
        }

        $scope = $this->describe($filters);
        // Logged first: the file's last hash then covers this export too.
        PersonalDataAccess::record($request->user(), null, 'log_export', $scope);

        $entries = $this->logEntries($filters)->limit(AuditLogWorkbook::MAX_ROWS)->get();
        $company = CompanySetting::current()->name ?? $current->get()->name;
        $path = $workbook->toXlsx($entries, $chain->check($current->idOrFail()), $company, $scope);

        return response()->download($path, AuditLogWorkbook::fileName())->deleteFileAfterSend();
    }

    /**
     * What the page and its export are limited to; anything unreadable is ignored.
     *
     * @return array{person: int|null, action: string|null, from: string|null, to: string|null}
     */
    private function logFilters(Request $request): array
    {
        $action = $request->string('action')->toString();
        $day = function (string $key) use ($request): ?string {
            $value = $request->string($key)->toString();

            return Carbon::canBeCreatedFromFormat($value, 'Y-m-d') ? $value : null;
        };

        return [
            'person' => $request->integer('person') ?: null,
            'action' => array_key_exists($action, PersonalDataAccess::ACTIONS) ? $action : null,
            'from' => $day('from'),
            'to' => $day('to'),
        ];
    }

    /**
     * Latest first. The days are Moroccan days.
     *
     * @param  array{person: int|null, action: string|null, from: string|null, to: string|null}  $filters
     * @return Builder<PersonalDataAccess>
     */
    private function logEntries(array $filters): Builder
    {
        $midnight = fn (string $day) => Carbon::parse($day, config('conge.reminders.timezone'))->startOfDay();

        return PersonalDataAccess::with(['actor:id,name', 'subject:id,name'])
            ->when($filters['person'], fn ($q, $id) => $q->where(fn ($q) => $q->where('subject_id', $id)->orWhere('actor_id', $id)))
            ->when($filters['action'], fn ($q, $action) => $q->where('action', $action))
            ->when($filters['from'], fn ($q, $day) => $q->where('created_at', '>=', $midnight($day)->utc()))
            ->when($filters['to'], fn ($q, $day) => $q->where('created_at', '<', $midnight($day)->addDay()->utc()))
            ->latest('number');
    }

    /** @param  array{person: int|null, action: string|null, from: string|null, to: string|null}  $filters */
    private function describe(array $filters): string
    {
        $day = fn (string $value) => Carbon::parse($value)->format('d/m/Y');

        return implode(', ', array_filter([
            match (true) {
                $filters['from'] && $filters['to'] => "Du {$day($filters['from'])} au {$day($filters['to'])}",
                (bool) $filters['from'] => "Depuis le {$day($filters['from'])}",
                (bool) $filters['to'] => "Jusqu'au {$day($filters['to'])}",
                default => 'Toutes les dates',
            },
            $filters['person'] ? 'personne : '.(User::find($filters['person'])->name ?? "n° {$filters['person']}") : null,
            $filters['action'] ? 'action : '.PersonalDataAccess::ACTIONS[$filters['action']] : null,
        ]));
    }

    /** Applies the retention periods now (role:admin). */
    public function applyRetention(Request $request, DataRetention $retention): RedirectResponse
    {
        $done = $retention->apply($request->user());
        $total = array_sum($done);

        return back()->with('success', $total === 0
            ? 'Rien à supprimer pour le moment.'
            : "Conservation appliquée : {$done['certificates']} certificat(s) médical(aux), {$done['personal']} dossier(s) d'anciens employés, {$done['anonymize']} anonymisation(s), {$done['candidates']} candidature(s) expirée(s).");
    }

    /** The company's own retention periods (role:admin). Deletes nothing: the page then lists what is due. */
    public function updateRetention(Request $request, PrivacyNotices $notices, CurrentCompany $current): RedirectResponse
    {
        $rules = collect(RetentionRules::LIMITS)->map(fn (array $limits) => ['required', 'integer', 'between:'.implode(',', $limits)])->all();
        // By type of folder document, shorter than the folder; empty = as the folder.
        $rules['documents'] = ['sometimes', 'array:'.implode(',', array_column(DocumentCategory::cases(), 'value'))];
        $rules['documents.*'] = ['nullable', 'integer', 'min:1', 'lte:personal_data_years'];
        $validated = $request->validate($rules, ['documents.*.lte' => 'Un type de document ne peut pas être gardé plus longtemps que le dossier.'], [
            'medical_certificates_years' => 'certificats médicaux', 'personal_data_years' => 'dossier d\'un ancien employé',
            'anonymize_after_years' => 'anonymisation', 'candidates_years' => 'candidatures non retenues',
            'documents.*' => 'durée du type de document',
        ]);

        $company = $current->get();
        $before = RetentionRules::all($company);
        $years = array_map(intval(...), array_intersect_key($validated, RetentionRules::LIMITS));
        $documentsBefore = RetentionRules::documents($company);
        // Absent (not sent): unchanged. As long as the folder: not a rule of its own.
        $documents = array_filter(
            array_map(intval(...), $validated['documents'] ?? $documentsBefore),
            fn (int $value) => $value >= 1 && $value < $years['personal_data_years'],
        );
        if ($years == $before && $documents == $documentsBefore) {
            return back()->with('success', 'Aucun changement.');
        }

        $company->forceFill(['retention_settings' => [...$years, ...($documents === [] ? [] : ['documents' => $documents])]])->save();
        $notices->current($company);
        $changes = collect($years)
            ->filter(fn (int $value, string $key) => $value !== $before[$key])
            ->map(fn (int $value, string $key) => self::PERIODS[$key]." {$before[$key]} → {$value} ans");
        if ($documents != $documentsBefore) {
            $changes->push('par type de document : '.(RetentionRules::documentsText($company) ?? 'comme le dossier'));
        }
        PersonalDataAccess::record($request->user(), null, 'privacy_settings', Str::limit('Durées de conservation : '.$changes->implode(', '), 250));

        return back()->with('success', 'Durées enregistrées. La notice a changé : chacun la lira à sa prochaine connexion.');
    }

    /** The company's steps with the CNDP, and where its data is kept (role:admin). */
    public function updateSteps(Request $request, PrivacyNotices $notices, CurrentCompany $current): RedirectResponse
    {
        $steps = $request->validate([
            'authorization_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'transfer_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hosting' => ['nullable', Rule::in(array_keys(PrivacyNotices::HOSTING))],
        ], [], ['authorization_on' => 'date de la demande', 'transfer_on' => 'date de la notification', 'hosting' => 'lieu d\'hébergement']);

        $company = $current->get();
        $required = $company->privacy_notice_required;
        $company->forceFill(['cndp_steps' => [...(array) $company->cndp_steps, ...$steps]])->save();
        $notices->current($company);
        PersonalDataAccess::record($request->user(), null, 'privacy_settings', 'Démarches CNDP');

        return back()->with('success', $company->privacy_notice_required > $required
            ? 'Démarches enregistrées. La notice a changé : chacun la lira à sa prochaine connexion.'
            : 'Démarches enregistrées.');
    }

    private function download(User $user, PersonalDataExport $export, bool $byHr = false): BinaryFileResponse
    {
        return response()->download($export->zip($user, $byHr), PersonalDataExport::fileName($user))->deleteFileAfterSend();
    }
}
