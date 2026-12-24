<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Each company works on its own subdomain: {slug}.{app.domain}
 * (atlas.tadbir-rh.ma, or atlas.localhost:8000 in local dev). The bare domain
 * (and www.) is the platform's own site, with no company.
 *
 * On a host without subdomains, single() is true and every company shares one
 * address: the signed-in user's company is the one worked on, a public link
 * names its own (ResolveCompanyFromHost), and the platform administration is
 * at /plateforme instead of admin.{domain}.
 */
class CompanyHost
{
    /**
     * Subdomains that never name a company: the platform's own (admin. from
     * 8.28), technical ones, and words that would mislead visitors.
     */
    /** The public demo's subdomain (9.5): reserved, so no company can sign up with it. */
    public const DEMO = 'demo';

    public const RESERVED = [
        'www', 'www2', 'admin', 'administration', 'app', 'api', 'mail', 'webmail', 'email', 'smtp', 'imap', 'pop',
        'ftp', 'ns1', 'ns2', 'static', 'assets', 'cdn', 'media', 'files', 'help', 'aide', 'support', 'status',
        'blog', 'docs', 'demo', 'dev', 'staging', 'test', 'sandbox', 'billing', 'facturation', 'login', 'connexion',
        'signup', 'inscription', 'compte', 'account', 'dashboard', 'portal', 'platform', 'plateforme', 'root',
        'careers', 'carrieres', 'conge', 'conges', 'rh', 'hr', 'paie', 'payroll', 'security', 'securite',
    ];

    /** One address: where the platform administration is. */
    public const PLATFORM_PATH = 'plateforme';

    /** One address: the query parameter naming the company on its careers pages, logo and app icons. */
    public const SPACE = 'espace';

    /** @var array<int, string|null> Slugs by company id, for building URLs. */
    private array $slugs = [];

    /** Installed on a client's own server: one company (Company::FIRST), without the platform (config app.on_premise). */
    public static function onPremise(): bool
    {
        return (bool) config('app.on_premise');
    }

    /** Whether every company shares one address (config app.single_address). */
    public static function single(): bool
    {
        if (self::onPremise()) {
            return true;
        }

        $setting = config('app.single_address');

        // A *.laravel.cloud address has no subdomains: no setting needed there.
        return $setting === null || $setting === ''
            ? str_ends_with(self::domain(), '.laravel.cloud')
            : filter_var($setting, FILTER_VALIDATE_BOOLEAN);
    }

    public static function domain(): string
    {
        return strtolower((string) config('app.domain'));
    }

    /**
     * The company slug in $host ("atlas" in atlas.tadbir-rh.ma), or null for the
     * bare domain, www. and any host outside the domain (an IP address…).
     */
    public static function slugFrom(string $host): ?string
    {
        $host = strtolower($host);
        $suffix = '.'.self::domain();

        if (self::single() || ! str_ends_with($host, $suffix)) {
            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        // "demo" is reserved for sign-up, but it is the public demo's address (9.5).
        return $slug === '' || str_contains($slug, '.') || (in_array($slug, self::RESERVED, true) && $slug !== self::DEMO) ? null : $slug;
    }

    /** The platform administration's host (8.28): admin.{domain}. */
    public static function adminHost(): string
    {
        return 'admin.'.self::domain();
    }

    public static function isAdmin(Request $request): bool
    {
        return self::single()
            ? $request->is(self::PLATFORM_PATH, self::PLATFORM_PATH.'/*')
            : strtolower($request->getHost()) === self::adminHost();
    }

    /** The full URL of $path in the platform administration. */
    public static function adminUrl(string $path = ''): string
    {
        $root = rtrim((string) config('app.url'), '/');
        $root = self::single()
            ? $root.'/'.self::PLATFORM_PATH
            : preg_replace('~^(https?://)[^/:]+~i', '${1}'.self::adminHost(), $root, 1);

        return rtrim($root.'/'.ltrim($path, '/'), '/');
    }

    /** Whether $host is the domain itself or one of its subdomains. */
    public static function isOurs(string $host): bool
    {
        $host = strtolower($host);

        return $host === self::domain() || str_ends_with($host, '.'.self::domain());
    }

    /**
     * $root ("http://localhost:8000", "https://other.tadbir-rh.ma") with the
     * host of $companyId's subdomain; scheme and port are kept. Roots outside
     * our domain are left alone.
     */
    public function rootFor(?int $companyId, string $root): string
    {
        $slug = $companyId === null ? null : $this->slug($companyId);
        $host = parse_url($root, PHP_URL_HOST);

        if (self::single() || $slug === null || ! is_string($host) || ! self::isOurs($host)) {
            return $root;
        }

        return preg_replace('~^(https?://)[^/:]+~i', '${1}'.$slug.'.'.self::domain(), $root, 1);
    }

    /** The full URL of $path on $company's subdomain (or on the one address). */
    public function url(Company $company, string $path = '/'): string
    {
        if (self::single()) {
            return rtrim((string) config('app.url'), '/').$this->publicPath($company, $path);
        }

        $this->slugs[$company->id] = $company->slug;

        return rtrim($this->rootFor($company->id, rtrim((string) config('app.url'), '/')), '/').'/'.ltrim($path, '/');
    }

    /**
     * $path as a visitor of $company opens it. On one address its careers
     * pages, open to all, say whose they are: /carrieres?espace=atlas.
     */
    public function publicPath(Company $company, string $path): string
    {
        $path = '/'.ltrim($path, '/');

        return self::single() && preg_match('~^/carrieres(/|$)~', $path) === 1
            ? $path.'?'.self::SPACE.'='.$company->slug
            : $path;
    }

    /**
     * Query parameters naming the company, for the files a browser asks for
     * without its session (app icons) or keeps by URL (logo): needed on one
     * address only, where they would all have the same URL.
     *
     * @return array<string, string>
     */
    public function spaceQuery(?int $companyId): array
    {
        $slug = self::single() && $companyId !== null ? $this->slug($companyId) : null;

        return $slug === null ? [] : [self::SPACE => $slug];
    }

    /** A free slug for a company named $name: on one address nobody chooses theirs. */
    public static function slugFor(string $name): string
    {
        $base = rtrim(substr(Str::slug($name), 0, 30), '-');
        $base = strlen($base) < 3 ? rtrim('entreprise-'.$base, '-') : $base;

        $slug = $base;
        for ($i = 2; in_array($slug, self::RESERVED, true) || Company::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * One address, one session for both sign-ins (company space, platform
     * administration): forget the page asked for before signing in when it
     * belongs to the other one. $admin: signing in to the administration.
     */
    public static function forgetOthersIntended(Request $request, bool $admin): void
    {
        $intended = self::single() ? $request->session()->get('url.intended') : null;

        if (is_string($intended) && self::isAdmin(Request::create($intended)) !== $admin) {
            $request->session()->forget('url.intended');
        }
    }

    public function flush(): void
    {
        $this->slugs = [];
    }

    private function slug(int $companyId): ?string
    {
        if (! array_key_exists($companyId, $this->slugs)) {
            $this->slugs[$companyId] = Company::query()->whereKey($companyId)->value('slug');
        }

        return $this->slugs[$companyId];
    }
}
