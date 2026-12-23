<?php

namespace App\Http\Controllers;

use App\Enums\AttestationStatus;
use App\Models\Attestation;
use App\Support\CurrentCompany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public page behind the QR code of an attestation: whoever received the
 * document (bank, consulate, landlord…) sees whether the company really issued
 * it and whether it is still valid. On the company's subdomain, without
 * signing in, so it shows only what is needed to compare with the paper:
 * never the full name, the CIN, the salary or the reason it was revoked.
 */
class AttestationVerificationController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        // On one address the code names the company: without one, nobody issued it.
        $attestation = ! app(CurrentCompany::class)->has() ? null : Attestation::query()
            ->where('verification_code', Attestation::normalizeCode($code))
            ->whereIn('status', [AttestationStatus::Issued, AttestationStatus::Revoked])
            ->first();

        $response = Inertia::render('VerifyAttestation', [
            'attestation' => $attestation === null ? null : [
                'revoked_at' => $attestation->revoked_at?->toDateString(),
                'revoked' => $attestation->status === AttestationStatus::Revoked,
                'type_label' => $attestation->type->label(),
                'number' => $attestation->number,
                'issued_at' => $attestation->issued_at->toDateString(),
                // As printed, even if the company or the employee changed name since.
                'company' => $attestation->snapshot['company']['name'],
                'initials' => $attestation->printedInitials(),
            ],
        ])->toResponse($request);

        $response->setStatusCode($attestation === null ? 404 : 200);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
