<?php

use App\Models\CompanySetting;
use App\Support\CompanyHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake(CompanySetting::DISK));

/** The color of one pixel of a PNG response, as #rrggbb. */
function pixel(string $png, int $x, int $y): string
{
    $image = imagecreatefromstring($png);
    $rgb = imagecolorat($image, $x, $y);

    return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

test('before the company is set up, the app installs under its own name and default color', function () {
    $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json')
        ->assertJson([
            'name' => config('app.name'),
            'short_name' => config('app.name'),
            'start_url' => '/dashboard',
            'display' => 'standalone',
            'theme_color' => CompanySetting::DEFAULT_COLOR,
        ])
        ->assertJsonCount(3, 'icons');

    $icon = $this->get('/app-icon/192.png')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
    expect(getimagesizefromstring($icon)[0])->toBe(192)
        ->and(pixel($icon, 2, 2))->toBe(strtolower(CompanySetting::DEFAULT_COLOR))
        // The product's first letter, in white.
        ->and(collect(range(40, 152))->contains(fn (int $y) => pixel($icon, 96, $y) === '#ffffff'))->toBeTrue();
});

test('the app takes the company name and color, with its initials as the icon', function () {
    CompanySetting::create(['name' => 'Société Atlas Distribution Maroc', 'brand_color' => '#1D4E89']);

    $this->get('/manifest.webmanifest')->assertJson([
        'name' => 'Société Atlas Distribution Maroc',
        'short_name' => 'Société',
        'theme_color' => '#1D4E89',
    ]);

    $icon = $this->get('/app-icon/maskable.png')->assertOk()->getContent();
    expect(getimagesizefromstring($icon)[0])->toBe(512)
        ->and(pixel($icon, 2, 2))->toBe('#1d4e89')
        // The white letters cross the middle row.
        ->and(collect(range(100, 412))->contains(fn (int $x) => pixel($icon, $x, 256) === '#ffffff'))->toBeTrue();
});

test('with an uploaded logo, the icon is the logo on white', function () {
    $logo = imagecreatetruecolor(100, 50);
    imagefill($logo, 0, 0, imagecolorallocate($logo, 0, 128, 0));
    ob_start();
    imagepng($logo);
    Storage::disk(CompanySetting::DISK)->put('company/logo.png', ob_get_clean());
    CompanySetting::create(['name' => 'Atlas'])->forceFill(['logo_path' => 'company/logo.png'])->save();

    $icon = $this->get('/app-icon/apple.png')->assertOk()->getContent();

    expect(getimagesizefromstring($icon)[0])->toBe(180)
        ->and(pixel($icon, 2, 2))->toBe('#ffffff')
        ->and(pixel($icon, 90, 90))->toBe('#008000');
});

test('every page links the manifest and icons with a version that follows the branding', function () {
    $company = CompanySetting::create(['name' => 'Atlas', 'brand_color' => '#1D4E89']);

    $this->get('/login')
        ->assertSee('/manifest.webmanifest?v='.$company->updated_at->timestamp, false)
        ->assertSee('/app-icon/apple.png?v='.$company->updated_at->timestamp, false)
        ->assertSee('<meta name="theme-color" content="#1D4E89">', false);
})->skip(fn () => CompanyHost::single(), 'Only with a subdomain per company: see SingleAddressTest');

test('unknown icon variants do not exist', function () {
    $this->get('/app-icon/1024.png')->assertNotFound();
});
