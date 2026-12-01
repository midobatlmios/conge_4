<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Testing\TestResponse;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\CompanyPeople;
use Throwable;

/**
 * Isolation tests: company A (#1) and company B, each with an admin, an HR
 * user and an employee, set up before each test. In a Pest file:
 * uses(RefreshDatabase::class, TwoCompanies::class), then $this->a / $this->b.
 *
 * Every module's isolation test checks both ways: B's users get 404 on A's
 * pages, files, exports and PDFs (assertNotFoundFor), and none of A's rows
 * appear in B's lists, counts and Excel files (assertCannotSee) — next to a
 * check that A's own users do see them, so the test cannot pass by accident.
 */
trait TwoCompanies
{
    protected CompanyPeople $a;

    protected CompanyPeople $b;

    /** Called by Laravel before each test, after the database is refreshed. */
    protected function setUpTwoCompanies(): void
    {
        // No silent company #1 here: code that forgets the company must throw.
        app(CurrentCompany::class)->fallBackTo(null);

        $this->a = CompanyPeople::for(Company::findOrFail(Company::FIRST));
        $this->b = CompanyPeople::for(Company::create(['name' => 'Société B', 'slug' => 'societe-b']));
    }

    /** $user gets 404 on every one of $urls. */
    protected function assertNotFoundFor(User $user, string ...$urls): void
    {
        foreach ($urls as $url) {
            $status = $this->actingAs($user)->get($url)->getStatusCode();
            $this->assertSame(404, $status, "{$user->email} ({$user->company_id}) got {$status} instead of 404 on {$url}");
        }
    }

    /**
     * The response opened fine, yet shows none of $texts: in an Inertia
     * page's props, JSON, HTML, CSV or the cells of an Excel file. PDFs are
     * compressed: check them with assertNotFoundFor.
     */
    protected function assertCannotSee(TestResponse $response, string ...$texts): void
    {
        $response->assertSuccessful();
        $this->assertNotEmpty($texts, 'assertCannotSee() needs the texts to look for.');

        $content = $this->readableContent($response);
        foreach ($texts as $text) {
            $this->assertStringNotContainsString($text, $content, "The response shows \"{$text}\" from another company.");
        }
    }

    private function readableContent(TestResponse $response): string
    {
        $base = $response->baseResponse;

        if ($base instanceof BinaryFileResponse) {
            $path = $base->getFile()->getPathname();
            try {
                $workbook = IOFactory::load($path);
            } catch (Throwable) {
                return (string) file_get_contents($path);
            }

            return collect($workbook->getAllSheets())
                ->flatMap(fn ($sheet) => $sheet->toArray(null, false, false))
                ->flatten()->filter()->implode("\n");
        }

        if ($base instanceof StreamedResponse) {
            return $response->streamedContent();
        }

        $isInertia = $response->headers->has('X-Inertia')
            || ($response->original instanceof View && array_key_exists('page', $response->original->getData()));
        if ($isInertia || str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            // Decoded, so accents are compared as written rather than as é.
            $data = $isInertia ? $response->inertiaPage()['props'] : $response->json();

            return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return (string) $response->getContent();
    }
}
