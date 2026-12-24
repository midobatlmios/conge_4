<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\CompanyHost;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Find your space", the sign-in page of the bare domain: users sign in only
 * on their company's subdomain, so they type its address and go there.
 * Subdomains are public addresses: this reveals nothing about anyone's account.
 */
class WorkspaceController extends Controller
{
    public function find(Request $request): Response
    {
        $data = $request->validate(['workspace' => ['required', 'string', 'max:255']]);

        $company = Company::query()->where('slug', $this->slug($data['workspace']))->first();
        if ($company === null) {
            throw ValidationException::withMessages(['workspace' => 'Aucun espace à cette adresse. Vérifiez-la auprès de votre service RH.']);
        }

        return Inertia::location(app(CompanyHost::class)->url($company, '/login'));
    }

    /** "atlas", "atlas.tadbir-rh.ma" or "https://atlas.tadbir-rh.ma/login" → "atlas". */
    private function slug(string $typed): string
    {
        $typed = strtolower(trim($typed));
        $host = parse_url(str_contains($typed, '://') ? $typed : 'http://'.$typed, PHP_URL_HOST) ?: $typed;

        return CompanyHost::slugFrom($host) ?? $host;
    }
}
