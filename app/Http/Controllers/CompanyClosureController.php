<?php

namespace App\Http\Controllers;

use App\Models\PersonalDataAccess;
use App\Services\CompanyData;
use App\Services\Subscription;
use App\Support\SupportSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Leaving the platform (8.36, Administrateur only, on the Abonnement page):
 * download all the company's data as a ZIP at any time; close the account,
 * which deletes the data billing.closure_days later (companies:delete-closed)
 * unless cancelled before.
 */
class CompanyClosureController extends Controller
{
    public function export(Request $request, Subscription $subscription, CompanyData $data): BinaryFileResponse
    {
        // A support visit reads pages, one logged at a time: never everything at once, in clear.
        abort_if(SupportSession::active(), 403);
        $company = $subscription->company();
        PersonalDataAccess::record($request->user(), null, 'company_export', 'Export complet des données de l\'entreprise');

        return response()->download($data->export($company), $data->fileName($company))->deleteFileAfterSend();
    }

    public function close(Request $request, Subscription $subscription): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], [], ['password' => 'mot de passe']);
        $company = $subscription->company();
        abort_if($company->isClosing(), 409);

        $company->requestClosure($request->user());

        return back()->with('success', 'Fermeture enregistrée : les données seront supprimées le '.$company->deletion_on->format('d/m/Y').'. Vous pouvez encore l\'annuler d\'ici là.');
    }

    public function cancel(Subscription $subscription): RedirectResponse
    {
        $company = $subscription->company();
        abort_unless($company->isClosing(), 409);
        $company->cancelClosure();

        return back()->with('success', 'Fermeture annulée : votre compte reste ouvert.');
    }
}
