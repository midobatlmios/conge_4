<?php

/*
 * Subscription prices (ROADMAP.md §8): per active employee, in dirhams.
 * Shown on the public site (8.24); used for the invoices (8.33, invoices:generate).
 */
return [
    // Paid month by month.
    'monthly_price' => 50,

    // Per employee per month when the whole year is paid at once.
    'yearly_price' => 40,

    // An invoice is due this many days after it is issued.
    'payment_days' => 15,

    // Still unpaid this many days after its due date: the company's space becomes read-only (8.35).
    'read_only_after_days' => 15,

    // A closed account's data is deleted this many days after the request (8.36); until then it can be cancelled.
    'closure_days' => 30,

    // Who issues the invoices (the platform), printed on the invoice PDF (8.34).
    'issuer' => [
        'name' => env('BILLING_ISSUER_NAME', env('APP_NAME', 'Gestion des Congés')),
        'address' => env('BILLING_ISSUER_ADDRESS'),
        'city' => env('BILLING_ISSUER_CITY'),
        'ice' => env('BILLING_ISSUER_ICE'),
        'email' => env('BILLING_ISSUER_EMAIL'),
    ],
];
