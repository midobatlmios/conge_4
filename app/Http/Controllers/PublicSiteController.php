<?php

namespace App\Http\Controllers;

use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The bare domain's home page: what the product does, the prices and
 * "Créer mon espace". On a company's subdomain "/" opens the app instead.
 */
class PublicSiteController extends Controller
{
    public function home(Request $request): Response|RedirectResponse
    {
        if (app(CurrentCompany::class)->isSet()) {
            return redirect()->route($request->user() ? 'dashboard' : 'login');
        }

        return Inertia::render('Site/Home', [
            'prices' => [
                'monthly' => (int) config('billing.monthly_price'),
                'yearly' => (int) config('billing.yearly_price'),
            ],
            'domain' => CompanyHost::domain(),
        ]);
    }

    /** Terms of use and the personal data notice, accepted at sign-up. */
    public function terms(): Response
    {
        return Inertia::render('Site/Terms', [
            'prices' => [
                'monthly' => (int) config('billing.monthly_price'),
                'yearly' => (int) config('billing.yearly_price'),
            ],
            'contact' => config('mail.from.address'),
        ]);
    }
}
