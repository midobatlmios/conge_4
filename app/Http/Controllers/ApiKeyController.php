<?php

namespace App\Http\Controllers;

use App\Enums\ApiPermission;
use App\Http\Requests\Admin\ApiKeyRequest;
use App\Models\ApiKey;
use App\Models\ApiKeyUsage;
use App\Models\PersonalDataAccess;
use App\Models\User;
use App\Services\PrivacyNotices;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * « Connexions API » (T7), for the Administrateur: the programs connected to
 * the company's space, and their keys. A key is shown once, when it is made.
 */
class ApiKeyController extends Controller
{
    /** Session key: the key just made, encrypted, until the page has shown it. */
    private const NEW_KEY = 'new_api_key';

    /** Calls are counted over this many days, today included. */
    private const DAYS = 30;

    /** Working keys first. */
    private const ORDER = [ApiKey::ACTIVE => 0, ApiKey::EXPIRED => 1, ApiKey::REVOKED => 2];

    public function __construct(private readonly PrivacyNotices $notices, private readonly CurrentCompany $current) {}

    public function index(Request $request): Response
    {
        $usage = ApiKeyUsage::query()
            ->where('day', '>', today()->subDays(self::DAYS)->toDateString())
            ->groupBy('api_key_id')
            ->selectRaw('api_key_id, sum(calls) as calls, sum(failed) as failed')
            ->get()->keyBy('api_key_id');

        $page = Inertia::render('Admin/Api', [
            'keys' => ApiKey::query()->with(['creator:id,name', 'revoker:id,name'])->latest('id')->get()
                ->sortBy(fn (ApiKey $key) => self::ORDER[$key->state()])
                ->map(fn (ApiKey $key) => $this->present($key, $usage->get($key->id)))->values(),
            // The platform's support looks at this page too (8.32), never at a key.
            'newKey' => SupportSession::active() ? null : $this->newKey($request),
            'permissions' => array_map(fn (ApiPermission $permission) => [
                'value' => $permission->value, 'label' => $permission->label(), 'description' => $permission->description(),
            ], ApiPermission::cases()),
            'limits' => [
                'callsPerMinute' => (int) config('api.calls_per_minute'),
                'days' => self::DAYS,
                // The dates the end date may take, and the one proposed.
                'firstDay' => today()->addDay()->toDateString(),
                'lastDay' => ApiKeyRequest::lastDay()->toDateString(),
                'proposedDay' => today()->addMonthsNoOverflow((int) config('api.months'))->toDateString(),
            ],
            // Whether the next key has everyone accept the notice again, without and with the reasons.
            'notice' => [
                'again' => $this->notices->connectionMustBeAccepted(false),
                'againWithReasons' => $this->notices->connectionMustBeAccepted(true),
                'people' => User::active()->count(),
            ],
            'baseUrl' => url('/api/v1'),
            'docsUrl' => route('api.docs'),
        ])->toResponse($request);
        // It may hold a new key: no copy in the browser's cache.
        $page->headers->set('Cache-Control', 'no-store, private');

        return $page;
    }

    public function store(ApiKeyRequest $request): RedirectResponse
    {
        [$key, $text] = DB::transaction(function () use ($request) {
            $key = new ApiKey([...$request->details(), 'permissions' => $request->permissions(), 'created_by' => $request->user()->id]);
            $text = $key->issue();
            $this->record($request, "Clé créée : {$key->name} ({$key->permissionsText()}), jusqu'au {$key->expires_on->format('d/m/Y')}");

            return [$key, $text];
        });
        // Not a flash: the notice, to accept again after the first key, may come before this page.
        $request->session()->put(self::NEW_KEY, ['id' => $key->id, 'text' => Crypt::encryptString($text)]);

        return to_route('admin.api.index')->with('success', 'Clé créée.');
    }

    /** Anything but what it reads. A later end date brings an expired key back to work. */
    public function update(ApiKeyRequest $request, ApiKey $key): RedirectResponse
    {
        abort_if($key->state() === ApiKey::REVOKED, 409);
        $key->fill($request->details());

        if ($key->isDirty()) {
            $changes = implode(', ', array_filter([
                $key->isDirty('name') ? "avant « {$key->getOriginal('name')} »" : null,
                $key->isDirty('purpose') ? 'usage' : null,
                $key->isDirty('provider') ? 'prestataire' : null,
                $key->isDirty('cndp_authorised_on') ? 'autorisation CNDP' : null,
                $key->isDirty('expires_on') ? "jusqu'au {$key->expires_on->format('d/m/Y')}" : null,
            ]));
            DB::transaction(function () use ($request, $key, $changes) {
                $key->save();
                $this->record($request, "Clé modifiée : {$key->name} ({$changes})");
            });
        }

        return to_route('admin.api.index')->with('success', 'Clé modifiée.');
    }

    /** Final: the program can no longer read anything, from now on. */
    public function destroy(Request $request, ApiKey $key): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        abort_if($key->state() === ApiKey::REVOKED, 409);

        DB::transaction(function () use ($request, $key) {
            $key->revoke($request->user());
            $this->record($request, "Clé retirée : {$key->name}");
        });

        return to_route('admin.api.index')->with('success', 'Clé retirée : ce logiciel ne peut plus rien lire.');
    }

    /** In the access log, and in the notice: it names the connected programs. */
    private function record(Request $request, string $detail): void
    {
        PersonalDataAccess::record($request->user(), null, 'api_key', $detail);
        $this->notices->current($this->current->get());
    }

    /** @return array{name: string, text: string}|null The key just made: shown once. */
    private function newKey(Request $request): ?array
    {
        $made = $request->session()->get(self::NEW_KEY);
        $key = is_array($made) ? ApiKey::query()->find($made['id']) : null;
        if ($key === null) {
            return null;
        }
        // Until the end of this request, as a flash: Inertia keeps those when it has the browser load the page again.
        $request->session()->now(self::NEW_KEY, $made);

        return ['name' => $key->name, 'text' => Crypt::decryptString($made['text'])];
    }

    /** @return array<string, mixed> */
    private function present(ApiKey $key, ?ApiKeyUsage $usage): array
    {
        $state = $key->state();
        $daysLeft = (int) today()->diffInDays($key->expires_on);

        return [
            'id' => $key->id,
            'name' => $key->name,
            'purpose' => $key->purpose,
            'provider' => $key->provider,
            // How it starts: enough to tell which key a program uses, not to use it.
            'start' => "rhk_{$key->prefix}_",
            'permissions' => $key->permissions,
            'state' => $state,
            'expires_on' => $key->expires_on->toDateString(),
            // Only when the end is near.
            'days_left' => $state === ApiKey::ACTIVE && $daysLeft <= config('api.expiry_reminder_days') ? $daysLeft : null,
            'cndp_authorised_on' => $key->cndp_authorised_on?->toDateString(),
            'created_at' => $key->created_at?->toIso8601String(),
            'created_by' => $key->creator?->name,
            'revoked_at' => $key->revoked_at?->toIso8601String(),
            'revoked_by' => $key->revoker?->name,
            'last_used_at' => $key->last_used_at?->toIso8601String(),
            'last_ip' => $key->last_ip,
            'calls' => (int) ($usage->calls ?? 0),
            'failed' => (int) ($usage->failed ?? 0),
        ];
    }
}
