<?php

use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Concerns\TwoCompanies;

/* 8.24: the bare domain is the public site; a company's subdomain opens the app. */

uses(RefreshDatabase::class, TwoCompanies::class);

function platformUrl(string $path): string
{
    return rtrim(config('app.url'), '/').$path;
}

test('the bare domain shows the public site with the prices', function () {
    config(['billing.monthly_price' => 50, 'billing.yearly_price' => 40]);

    $this->get(platformUrl('/'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Site/Home')
        ->where('prices', ['monthly' => 50, 'yearly' => 40])
        ->where('domain', config('app.domain'))
        // No company here: its name and colors never show.
        ->where('brand.name', null));
});

test('the product name comes from the settings: no page writes it', function () {
    config(['app.name' => 'Autre nom']);
    $this->get(platformUrl('/'))->assertInertia(fn ($page) => $page->where('name', 'Autre nom'));

    // app.tsx and ssr.tsx only have it as a fallback for the tab title (VITE_APP_NAME).
    $pages = collect(File::allFiles([resource_path('js'), resource_path('views'), app_path()]))
        ->reject(fn ($file) => in_array($file->getRelativePathname(), ['app.tsx', 'ssr.tsx'], true))
        ->filter(fn ($file) => Str::contains($file->getContents(), ['Tadbir RH', 'Gestion des Congés']))
        ->map(fn ($file) => $file->getRelativePathname());

    expect($pages->all())->toBe([]);
});

test('the public site opens in the visitor\'s language', function () {
    $this->put(platformUrl('/locale'), ['locale' => 'ar']);

    $this->get(platformUrl('/'))->assertInertia(fn ($page) => $page->component('Site/Home')->where('locale', 'ar'));
});

test('"/" on a company\'s address opens the app', function () {
    $this->get($this->a->url('/'))->assertRedirect($this->a->url('/login'));
    $this->actingAs($this->a->employee)->get($this->a->url('/'))->assertRedirect($this->a->url('/dashboard'));
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('"Créer mon espace" belongs to the bare domain', function () {
    $this->get(platformUrl('/creer-mon-espace'))->assertOk()->assertInertia(fn ($page) => $page->component('Site/Signup'));
    $this->get($this->a->url('/creer-mon-espace'))->assertRedirect(platformUrl('/creer-mon-espace'));
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

/* 9.1: « Sécurité et données », one click from the home page and the footer. */

test('the security page shows the rules the app really applies', function () {
    config(['billing.closure_days' => 30, 'conge.retention.medical_certificates_years' => 2]);

    $this->get(platformUrl('/securite'))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Site/Security')
        ->where('closureDays', 30)
        ->where('supportDays', App\Http\Controllers\SupportAccessController::DAYS)
        ->where('supportMinutes', App\Support\SupportSession::MAX_MINUTES)
        ->where('retention.medical', 2)
        // No company here: its name and colors never show.
        ->where('brand.name', null));
});

test('hosting and backups show only once they are filled in', function () {
    config(['site.hosting_provider' => null, 'site.hosting_region' => null, 'site.backup_days' => null]);

    $this->get(platformUrl('/securite'))->assertInertia(fn ($page) => $page
        ->where('hosting', ['provider' => null, 'region' => null, 'backupDays' => null]));

    config(['site.hosting_provider' => 'Laravel Cloud', 'site.hosting_region' => 'Union européenne', 'site.backup_days' => 7]);

    $this->get(platformUrl('/securite'))->assertInertia(fn ($page) => $page
        ->where('hosting', ['provider' => 'Laravel Cloud', 'region' => 'Union européenne', 'backupDays' => 7]));
});

test('the home page and the footer link to the security page', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));
    $layout = file_get_contents(resource_path('js/layouts/site-layout.tsx'));

    expect($home)->toContain("route('security')")
        ->and($layout)->toContain("route('security')");
    // How to connect other software (T7).
    expect($home)->toContain("route('api.docs')")
        ->and($layout)->toContain("route('api.docs')");
});

/* 9.2: the named tools on the home page each match a working feature. */

test('every tool named on the home page is a feature of the app', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));

    foreach (['e-BDS · Damancom', 'Excel', 'PDF', 'Outlook · Google Agenda'] as $tool) {
        expect($home)->toContain("name: '{$tool}'");
    }

    // e-BDS, Excel import and exports, PDF payslips and attestations, iCal feed.
    foreach ([
        'admin.payroll-runs.cnss', 'admin.import.template', 'admin.attendance.export', 'admin.payroll.export',
        'admin.indicators.export', 'payslips.pdf', 'attestations.pdf', 'calendar.feed',
    ] as $route) {
        expect(Illuminate\Support\Facades\Route::has($route))->toBeTrue("Route {$route} is gone: update the tools row.");
    }
});

/* 9.3: "Excel ou Tadbir RH": the six topics of the roadmap, and no competitor named. */

test('the Excel comparison covers its topics and names no competitor', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));

    foreach (['Soldes de congé', 'CNSS', 'Validations', 'Historique', 'Téléphone', 'Droits d’accès'] as $topic) {
        expect($home)->toContain("topic: '{$topic}'");
    }

    expect($home)->not->toMatch('/\b(factorial|payfit|sage|odoo|bamboohr|lucca)\b/i');
});

/* 9.4: « Côté employé »: a leave request, clocking in and payslips, as real phone screenshots. */

test('the employee strip shows its three phone screenshots', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));

    foreach (['employe-demande.jpg', 'employe-pointage.jpg', 'employe-bulletins.jpg'] as $file) {
        expect($home)->toContain("/images/site/{$file}")
            ->and(public_path("images/site/{$file}"))->toBeFile();
    }

    expect($home)->toContain("shot: 'leaveRequest'")
        ->toContain("shot: 'clockIn'")
        ->toContain("shot: 'payslips'");
});

/* 9.11: the other modules: a tile each, then the smaller features; pages that exist, real pictures, three languages. */

test('every module named on the home page exists, with its picture and its translations', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));
    $modules = Illuminate\Support\Str::betweenFirst($home, 'const MODULES', "\n];");
    $others = Illuminate\Support\Str::betweenFirst($home, 'const ALSO_INCLUDED', "\n];");

    foreach (['Formation et compétences', 'Notes de frais', 'Prêts et avances', 'Arrivées et départs', 'Santé au travail', 'Matériel'] as $module) {
        expect($modules)->toContain("name: '{$module}'");
    }

    preg_match_all("/route: '([a-z.\-]+)'/", $modules.$others, $routes);
    expect($routes[1])->toHaveCount(12);
    foreach ([...$routes[1], 'planning.index', 'planning.pdf'] as $route) {
        expect(Illuminate\Support\Facades\Route::has($route))->toBeTrue("Route {$route} is gone: update the modules.");
    }

    preg_match_all('#/images/site/([\w-]+\.jpg)#', $home, $pictures);
    expect($pictures[1])->toContain('planning.jpg')->toContain('module-competences.jpg');
    foreach (array_unique($pictures[1]) as $file) {
        expect(public_path("images/site/{$file}"))->toBeFile();
    }

    preg_match_all("/(?:name|text|alt): '([^']+)'/u", $modules.$others, $texts);
    foreach (['en', 'ar'] as $locale) {
        $known = json_decode(file_get_contents(resource_path("js/lang/{$locale}.json")), true);
        expect(array_values(array_diff($texts[1], array_keys($known))))->toBe([]);
    }
});

/* 9.7: « Pour votre secteur »: four sectors, each tab tied to a feature that exists and its real screen. */

test('every sector tab shows a feature that exists', function () {
    $home = file_get_contents(resource_path('js/pages/Site/Home.tsx'));

    foreach (['Distribution', 'Clinique', 'Boulangerie', 'Conseil'] as $sector) {
        expect($home)->toContain("sector: '{$sector}'");
    }

    preg_match_all("/route: '([a-z.\-]+)'/", Illuminate\Support\Str::betweenFirst($home, 'const SECTORS', "\n];"), $routes);
    expect($routes[1])->toHaveCount(4);
    foreach ($routes[1] as $route) {
        expect(Illuminate\Support\Facades\Route::has($route))->toBeTrue("Route {$route} is gone: update the sector tabs.");
    }

    foreach (['pointage.jpg', 'calendrier.jpg', 'employe-pointage.jpg', 'evaluations.jpg'] as $file) {
        expect($home)->toContain("/images/site/{$file}")
            ->and(public_path("images/site/{$file}"))->toBeFile();
    }
});

/* 9.10: guides for search engines, linked from the footer, with the figures the app applies. */

test('each guide opens on the bare domain with the rules the app applies', function () {
    foreach (App\Http\Controllers\PublicSiteController::GUIDES as $slug => $title) {
        $this->get(platformUrl("/guides/{$slug}"))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Site/Guide')
            ->where('title', $title)
            ->where('leave.perYear', (int) config('conge.max_days_per_year'))
            ->where('cnss.ceiling', config('payroll.cnss_ceiling'))
            ->where('holidays', collect(App\Models\Holiday::NATIONAL)->map(fn ($name, $date) => ['date' => $date, 'name' => $name])->values()->all()));
    }

    $this->get(platformUrl('/guides/inconnu'))->assertNotFound();
});

test('the footer links to every guide, and the sitemap lists them', function () {
    $layout = file_get_contents(resource_path('js/layouts/site-layout.tsx'));
    $sitemap = $this->get(platformUrl('/sitemap.xml'))->assertOk()->assertHeader('Content-Type', 'application/xml')->getContent();

    foreach (App\Http\Controllers\PublicSiteController::GUIDES as $slug => $title) {
        expect($layout)->toContain("slug: '{$slug}', title: '{$title}'")
            ->and($sitemap)->toContain(route('guides.show', $slug));
    }
    expect($sitemap)->toContain(route('contact'))->toContain(route('security'));
});

test('the worked example of the leave guide is what the app computes', function () {
    $this->travelTo('2026-06-30 10:00:00');
    $employee = app(App\Support\CurrentCompany::class)->run($this->a->company, fn () => App\Models\User::factory()->create(['hire_date' => '2020-03-01']));

    // Guide.tsx: hired 1 March 2020, 18 + 1.5 = 19.5 days for 2026, 9.5 earned by 30 June.
    app(App\Support\CurrentCompany::class)->run($this->a->company, function () use ($employee) {
        $calculator = app(App\Services\LeaveCalculator::class);
        expect($calculator->annualEntitlement($employee, 2026))->toEqual(19.5)
            ->and($calculator->earnedDays($employee, 2026, '2026-06-30'))->toEqual(9.5);
    });
});
