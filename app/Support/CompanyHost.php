<?php

namespace App\Support;

use App\Models\Company;

/**
 * Each company works on its own subdomain: {slug}.{app.domain}
 * (atlas.conge.ma, or atlas.localhost:8000 in local dev). The bare domain
 * (and www.) is the platform's own site, with no company.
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

    /** @var array<int, string|null> Slugs by company id, for building URLs. */
    private array $slugs = [];

    public static function domain(): string
    {
        return strtolower((string) config('app.domain'));
    }

    /**
     * The company slug in $host ("atlas" in atlas.conge.ma), or null for the
     * bare domain, www. and any host outside the domain (an IP address…).
     */
    public static function slugFrom(string $host): ?string
    {
        $host = strtolower($host);
        $suffix = '.'.self::domain();

        if (! str_ends_with($host, $suffix)) {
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

    public static function isAdmin(string $host): bool
    {
        return strtolower($host) === self::adminHost();
    }

    /** Whether $host is the domain itself or one of its subdomains. */
    public static function isOurs(string $host): bool
    {
        $host = strtolower($host);

        return $host === self::domain() || str_ends_with($host, '.'.self::domain());
    }

    /**
     * $root ("http://localhost:8000", "https://other.conge.ma") with the
     * host of $companyId's subdomain; scheme and port are kept. Roots outside
     * our domain are left alone.
     */
    public function rootFor(?int $companyId, string $root): string
    {
        $slug = $companyId === null ? null : $this->slug($companyId);
        $host = parse_url($root, PHP_URL_HOST);

        if ($slug === null || ! is_string($host) || ! self::isOurs($host)) {
            return $root;
        }

        return preg_replace('~^(https?://)[^/:]+~i', '${1}'.$slug.'.'.self::domain(), $root, 1);
    }

    /** The full URL of $path on $company's subdomain. */
    public function url(Company $company, string $path = '/'): string
    {
        $this->slugs[$company->id] = $company->slug;

        return rtrim($this->rootFor($company->id, rtrim((string) config('app.url'), '/')), '/').'/'.ltrim($path, '/');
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
