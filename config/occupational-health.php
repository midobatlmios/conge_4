<?php

/*
 * Occupational health (roadmap 7.7).
 *
 * Visits: Labour Code art. 327 (consolidated text on adala.justice.gov.ma,
 * read 2026-12-23). It binds companies that must have an occupational health
 * service (art. 304: 50 employees or more, or exposed to occupational
 * diseases); the others can follow the same rhythm.
 *
 * Accidents: loi 18-12, as summed up in the employers' guide (« Guide pratique
 * de l'employeur sur les accidents du travail »). The law itself, and what loi
 * 27-23 (2025) changes, could not be read: to confirm with the insurer.
 */
return [
    'visits' => [
        'period_months' => 12,
        'period_months_minor' => 6, // under 18
        // A visit is also due after an absence longer than this (3 weeks) for sickness.
        'return_after_days' => 21,
        // Reminded this many days ahead.
        'alert_days' => 30,
        // Someone hired longer ago without any visit on record is listed apart, not reminded daily.
        'hiring_months' => 12,
    ],

    'accidents' => [
        // The employee tells the employer within 48 hours.
        'employee_report_hours' => 48,
        // The employer declares to the insurer within 5 days of being told…
        'insurer_days' => 5,
        // …then informs the labour administration within 5 days of that declaration.
        'labour_days' => 5,
        // Each medical certificate goes to the insurer within 48 hours of its reception.
        'certificate_days' => 2,
    ],
];
