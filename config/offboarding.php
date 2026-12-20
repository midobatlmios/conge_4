<?php

/*
 * Departures and the final settlement (roadmap 7.1b). Figures from the
 * Moroccan Labour Code; have them checked by an accountant or a lawyer
 * before relying on them. HR can change every amount before locking it.
 */
return [
    // Notice in calendar days (décret n° 2-04-469), by staff category and
    // seniority: [up to N months of seniority => days]; the last one has no limit.
    'notice_days' => [
        'cadre' => [12 => 30, 60 => 60, null => 90],
        'employe' => [12 => 8, 60 => 30, null => 60],
        'ouvrier' => [12 => 8, 60 => 30, null => 60],
    ],

    // Dismissal indemnity (art. 52–53): hours of salary per year of service,
    // by band of seniority, after at least 6 months. Fractions of a year count pro rata.
    'severance_min_months' => 6,
    'severance_hours' => [
        5 => 96,     // years 1 to 5
        10 => 144,   // 6 to 10
        15 => 192,   // 11 to 15
        null => 240, // beyond 15
    ],

    // Legal working hours in a month (2 288 a year ÷ 12), to turn the monthly salary into an hourly one.
    'hours_per_month' => 191,

    // A day of notice not worked = monthly salary ÷ 30 (calendar days).
    'notice_day_divisor' => 30,
];
