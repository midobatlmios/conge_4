<?php

namespace App\Http\Controllers;

use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Services\IcalFeed;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Calendar subscriptions (iCal): the settings page with the private links,
 * and the feeds themselves, read by Outlook / Google Calendar with the secret
 * token in the URL (they cannot sign in).
 */
class CalendarFeedController extends Controller
{
    public function settings(Request $request): Response
    {
        $user = $request->user();
        $token = $user->calendar_token;

        return Inertia::render('settings/calendar', [
            'links' => $token ? [
                'me' => route('calendar.feed', ['token' => $token, 'feed' => 'me']),
                'team' => $user->approvesRequests() ? route('calendar.feed', ['token' => $token, 'feed' => 'team']) : null,
            ] : null,
            'approves' => $user->approvesRequests(),
        ]);
    }

    /** Creates the links, or replaces them (the old ones stop working). */
    public function regenerate(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => Str::random(48)])->save();

        return back()->with('success', 'Nouveaux liens d\'abonnement créés. Les anciens ne fonctionnent plus.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => null])->save();

        return back()->with('success', 'Abonnement désactivé : les liens ne fonctionnent plus.');
    }

    /** The .ics file. Unknown token, account deactivated, or no team: not found. */
    public function feed(string $token, string $feed, IcalFeed $ical): HttpResponse
    {
        // No one is logged in: the token finds the user, whose company then applies.
        // Links made before subdomains are on the bare domain: any company there;
        // on a subdomain, only that company's.
        $current = app(CurrentCompany::class);
        $user = User::withoutGlobalScope(CompanyScope::class)->where('calendar_token', $token)->whereNull('deactivated_at')
            ->when($current->isSet(), fn ($query) => $query->where('company_id', $current->id()))
            ->first();
        abort_unless($user && in_array($feed, ['me', 'team'], true), 404);

        // The owner's company, for this request only.
        return $current->run($user->company_id, function () use ($user, $feed, $ical) {
            abort_if($feed === 'team' && ! $user->approvesRequests(), 404);

            return response($feed === 'me' ? $ical->mine($user) : $ical->team($user), 200, [
                'Content-Type' => 'text/calendar; charset=utf-8',
                'Content-Disposition' => 'inline; filename="'.($feed === 'me' ? 'mes-conges' : 'mon-equipe').'.ics"',
                'Cache-Control' => 'private, max-age=900',
            ]);
        });
    }
}
