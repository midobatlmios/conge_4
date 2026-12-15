<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Notifications\ContactRequest;
use App\Support\CompanyHost;
use App\Support\CurrentCompany;
use App\Support\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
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
            // « Essayer la démo » (9.5): only once demo:refresh has built the demo.
            'demoUrl' => ($demo = Company::query()->where('status', Company::DEMO)->first())
                ? app(CompanyHost::class)->url($demo, '/essayer/'.DemoController::DEFAULT_PROFILE)
                : null,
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

    /** Contact (9.9): WhatsApp and phone when set, and a form that e-mails the platform. */
    public function contact(): Response
    {
        return Inertia::render('Site/Contact');
    }

    public function sendContact(Request $request): RedirectResponse
    {
        // Robots fill every field: a filled hidden field ends here, as if it worked.
        if (filled($request->input('website'))) {
            return back()->with('success', 'Message envoyé : nous vous répondons très vite.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'employees' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'message' => ['required', 'string', 'max:3000'],
        ], [], [
            'name' => 'nom', 'company' => 'entreprise', 'email' => 'e-mail', 'phone' => 'téléphone',
            'employees' => 'nombre d’employés', 'message' => 'message',
        ]);

        try {
            Notification::route('mail', self::contactEmail())->notify(new ContactRequest([
                'company' => null, 'phone' => null, 'employees' => null, ...$data,
            ]));
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Le message n’a pas pu partir. Réessayez dans un moment ou écrivez-nous directement.');
        }

        return back()->with('success', 'Message envoyé : nous vous répondons très vite.');
    }

    /** Where contact-form messages go: SITE_CONTACT_EMAIL, else the platform's sender address. */
    public static function contactEmail(): string
    {
        return config('site.contact_email') ?: config('mail.from.address');
    }

    /**
     * « Sécurité et données » (9.1): how the companies' data is kept apart,
     * who can see it, and how it leaves. Every figure comes from the config
     * the app itself applies, so the page cannot drift from the rules.
     */
    public function security(): Response
    {
        return Inertia::render('Site/Security', [
            'closureDays' => (int) config('billing.closure_days'),
            'supportDays' => SupportAccessController::DAYS,
            'supportMinutes' => SupportSession::MAX_MINUTES,
            'retention' => [
                'medical' => (int) config('conge.retention.medical_certificates_years'),
                'personal' => (int) config('conge.retention.personal_data_years'),
                'anonymize' => (int) config('conge.retention.anonymize_after_years'),
                'candidates' => (int) config('conge.retention.candidates_years'),
            ],
            'hosting' => [
                'provider' => config('site.hosting_provider'),
                'region' => config('site.hosting_region'),
                'backupDays' => config('site.backup_days'),
            ],
        ]);
    }
}
