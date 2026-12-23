<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LocaleController;
use App\Http\Requests\Auth\SignUpRequest;
use App\Models\User;
use App\Services\CompanySignUp;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * "Créer mon espace" on the bare domain (8.25): the form, the live check of
 * the address, the sign-up itself, then the one-time link that signs the new
 * Admin in on their company's subdomain.
 */
class SignUpController extends Controller
{
    public function create(): Response|RedirectResponse
    {
        // Sign-up belongs to the platform, not to a company's space.
        if (app(CurrentCompany::class)->isSet()) {
            return redirect()->away(rtrim((string) config('app.url'), '/').'/creer-mon-espace');
        }

        return Inertia::render('Site/Signup', [
            'domain' => CompanyHost::domain(),
            'prices' => ['monthly' => (int) config('billing.monthly_price'), 'yearly' => (int) config('billing.yearly_price')],
        ]);
    }

    /** Is this address free? Answers as the visitor types (rate-limited). */
    public function check(Request $request): JsonResponse
    {
        $slug = strtolower(trim((string) $request->query('slug')));
        $validator = Validator::make(['slug' => $slug], SignUpRequest::slugRules(), SignUpRequest::slugMessages());

        return response()->json([
            'slug' => $slug,
            'available' => $validator->passes(),
            'message' => $validator->errors()->first('slug') ?: null,
        ]);
    }

    public function store(SignUpRequest $request, CompanySignUp $signUp): HttpResponse
    {
        abort_if(app(CurrentCompany::class)->isSet(), 404);
        // Robots fill every field: a filled hidden field gets nothing.
        abort_if(filled($request->input('website')), 422);

        $result = $signUp->handle($request->safe()->only(['company_name', 'slug', 'name', 'email', 'password', 'billing_cycle']), LocaleController::current($request));

        // A full page load on the new address (Inertia cannot follow another host).
        return Inertia::location($result['welcomeUrl']);
    }

    /** On the new subdomain: the link from the sign-up signs its Admin in, once. */
    public function welcome(Request $request, string $token): RedirectResponse
    {
        $welcome = CompanySignUp::redeem($token);
        // Users of this subdomain's company only (company filter).
        $user = $welcome ? User::query()->find($welcome['user_id']) : null;
        abort_if($user === null || ! app(CurrentCompany::class)->isSet(), 404);

        Auth::login($user);
        $request->session()->regenerate();

        if (! $welcome['emailed']) {
            $request->session()->put(EmailVerificationNotificationController::FAILED, true);

            return redirect()->route('verification.notice');
        }

        return redirect()->route('verification.notice')
            ->with('success', 'Votre espace est créé. Confirmez votre adresse e-mail pour commencer.');
    }
}
