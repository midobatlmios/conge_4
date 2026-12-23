<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Support\CompanyHost;
use GdImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The installable app (PWA): its manifest and its home-screen icons, made
 * from the company's branding ("Entreprise" page) like the sidebar logo: the
 * uploaded logo on white, or else the initials on the accent color.
 *
 * Public (the sign-in page needs them). URLs carry a version (?v=) that
 * changes with the branding, so phones fetch the new icon after a change.
 */
class AppManifestController extends Controller
{
    /** Icon variant => [size in px, share of the side the logo or text may use]. */
    public const ICONS = [
        '192' => [192, 0.8],
        '512' => [512, 0.8],
        // Android crops "maskable" icons to a circle or a squircle: keep to the middle.
        'maskable' => [512, 0.56],
        'apple' => [180, 0.76],
    ];

    private const FONT = 'vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf';

    public function manifest(): JsonResponse
    {
        $company = CompanySetting::current();
        $icon = fn (string $variant) => self::iconUrl($variant, $company);

        return response()->json([
            'name' => self::name($company),
            'short_name' => self::shortName($company),
            'lang' => 'fr',
            'start_url' => '/dashboard',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $company->color(),
            'icons' => [
                ['src' => $icon('192'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('512'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('maskable'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function icon(string $variant): Response
    {
        [$size, $share] = self::ICONS[$variant] ?? abort(404);
        $company = CompanySetting::current();
        $image = $this->drawLogo($company, $size, $share) ?? $this->drawBadge($company, $size, $share);

        ob_start();
        imagepng($image);

        return response((string) ob_get_clean(), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public static function iconUrl(string $variant, ?CompanySetting $company = null): string
    {
        return route('pwa.icon', ['variant' => $variant, ...self::query($company ?? CompanySetting::current())]);
    }

    public static function manifestUrl(?CompanySetting $company = null): string
    {
        return route('pwa.manifest', self::query($company ?? CompanySetting::current()));
    }

    /** @return array<string, int|string> */
    private static function query(CompanySetting $company): array
    {
        return [...app(CompanyHost::class)->spaceQuery($company->company_id), 'v' => self::version($company)];
    }

    public static function name(CompanySetting $company): string
    {
        return $company->name ?: config('app.name');
    }

    /** Under the home-screen icon: the company name if short, else its first word. */
    public static function shortName(CompanySetting $company): string
    {
        if (! $company->name) {
            return 'Congés';
        }

        return Str::length($company->name) <= 12 ? $company->name : Str::limit(Str::before($company->name, ' '), 12, '');
    }

    private static function version(CompanySetting $company): int
    {
        return $company->updated_at?->timestamp ?? 0;
    }

    /** The uploaded logo, centered on white, or null without a readable logo. */
    private function drawLogo(CompanySetting $company, int $size, float $share): ?GdImage
    {
        if (! $company->logo_path || ! Storage::disk(CompanySetting::DISK)->exists($company->logo_path)) {
            return null;
        }

        $logo = @imagecreatefromstring((string) Storage::disk(CompanySetting::DISK)->get($company->logo_path));
        if (! $logo) {
            return null;
        }

        $image = $this->canvas($size, '#ffffff');
        $box = $size * $share;
        $scale = min($box / imagesx($logo), $box / imagesy($logo));
        $width = (int) round(imagesx($logo) * $scale);
        $height = (int) round(imagesy($logo) * $scale);
        imagecopyresampled($image, $logo, intdiv($size - $width, 2), intdiv($size - $height, 2), 0, 0, $width, $height, imagesx($logo), imagesy($logo));

        return $image;
    }

    /** The initials in white on the accent color (a calendar before the company has a name). */
    private function drawBadge(CompanySetting $company, int $size, float $share): GdImage
    {
        $image = $this->canvas($size, $company->color());
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $initials = $company->initials();

        if ($initials === '') {
            $this->drawCalendar($image, $size, $share, $white);

            return $image;
        }

        $font = base_path(self::FONT);
        // Two letters fill about the same width as one big one.
        $fontSize = $size * $share * (Str::length($initials) > 1 ? 0.42 : 0.6);
        $bounds = (array) imagettfbbox($fontSize, 0, $font, $initials);
        $x = ($size - ($bounds[2] - $bounds[0])) / 2 - $bounds[0];
        $y = ($size - ($bounds[1] - $bounds[7])) / 2 - $bounds[7];
        imagettftext($image, $fontSize, 0, (int) round($x), (int) round($y), $white, $font, $initials);

        return $image;
    }

    private function drawCalendar(GdImage $image, int $size, float $share, int $white): void
    {
        $side = $size * $share * 0.6;
        $left = (int) (($size - $side) / 2);
        $top = (int) (($size - $side) / 2 + $side * 0.05);
        $right = (int) ($left + $side);
        $bottom = (int) ($top + $side * 0.9);
        imagesetthickness($image, max(2, (int) ($size / 40)));
        imagerectangle($image, $left, $top, $right, $bottom, $white);
        imagefilledrectangle($image, $left, $top, $right, (int) ($top + $side * 0.2), $white);
        foreach ([0.3, 0.7] as $ring) {
            $x = (int) ($left + $side * $ring);
            imageline($image, $x, (int) ($top - $side * 0.1), $x, (int) ($top + $side * 0.08), $white);
        }
        // The check mark.
        imageline($image, (int) ($left + $side * 0.28), (int) ($top + $side * 0.55), (int) ($left + $side * 0.45), (int) ($top + $side * 0.72), $white);
        imageline($image, (int) ($left + $side * 0.45), (int) ($top + $side * 0.72), (int) ($left + $side * 0.74), (int) ($top + $side * 0.4), $white);
    }

    private function canvas(int $size, string $hex): GdImage
    {
        $image = imagecreatetruecolor($size, $size);
        [$red, $green, $blue] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        imagefill($image, 0, 0, (int) imagecolorallocate($image, (int) $red, (int) $green, (int) $blue));

        return $image;
    }
}
