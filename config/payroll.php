<?php

/*
| Moroccan payroll rates used to compute payslips (PayslipCalculator). Amounts in MAD.
|
| The rates below are those of 'first_year' (and of any month before it). They
| change with the finance law (loi de finances) and CNSS decisions: add what
| changes to 'years', under the first year it applies to. A payslip uses the
| rates of its own month's year, so an old month keeps its figures when it is
| recalculated. Read them through App\Support\PayrollRates, never directly.
| Have them checked by an accountant every January.
*/

return [
    'first_year' => 2025,

    // Legal monthly hours (44 h × 52 weeks ÷ 12): hourly rate = monthly salary ÷ this.
    'monthly_hours' => 191,

    // Value of one day of unpaid leave or unjustified absence: monthly salary ÷ this
    // (usual practice: 26 working days, 6-day basis); also the CNSS days of a full month.
    'days_per_month' => 26,

    // Lines Paie can add to a payslip; "taxable" lines enter the gross (CNSS, AMO, IR).
    // Transport and panier allowances are exempt only within legal caps: Paie enters
    // any part above the cap as a taxable line.
    'bonus_presets' => [
        ['label' => 'Prime de rendement', 'taxable' => true],
        ['label' => 'Prime exceptionnelle', 'taxable' => true],
        ['label' => 'Indemnité de transport', 'taxable' => false],
        ['label' => 'Prime de panier', 'taxable' => false],
    ],

    // Overtime premiums (Code du travail, art. 201): +25 % day, +50 % night or rest day, +100 % rest-day night.
    'overtime_rates' => ['25' => 1.25, '50' => 1.50, '100' => 2.00],

    // Work planned on a public holiday (art. 224): its hours are paid once more, on top of the
    // monthly salary, which already covers the day. 0 when the company gives a paid day of rest
    // instead (art. 225).
    'holiday_work_rate' => 1.00,

    // Prime d'ancienneté (art. 350): rate from completed years of service.
    'seniority' => [25 => 0.25, 20 => 0.20, 12 => 0.15, 5 => 0.10, 2 => 0.05],

    // Employee contributions.
    'cnss_employee_rate' => 0.0448,   // prestations sociales, on gross capped at the ceiling
    'cnss_ceiling' => 6000,
    'amo_employee_rate' => 0.0226,    // assurance maladie obligatoire, uncapped

    // Employer contributions (shown on the payslip and in the payroll cost).
    'employer' => [
        'cnss' => ['label' => 'CNSS prestations sociales', 'rate' => 0.0898, 'capped' => true],
        'family' => ['label' => 'Allocations familiales', 'rate' => 0.0640, 'capped' => false],
        'training' => ['label' => 'Taxe de formation professionnelle', 'rate' => 0.0160, 'capped' => false],
        'amo' => ['label' => 'AMO (dont participation)', 'rate' => 0.0411, 'capped' => false],
    ],

    // Frais professionnels: 35 % while the annual gross taxable ≤ 78 000, 25 % above; capped at 35 000 a year.
    'professional_expenses' => ['threshold_monthly' => 6500, 'low_rate' => 0.35, 'high_rate' => 0.25, 'cap_monthly' => 35000 / 12],

    // Monthly IR barème (loi de finances 2025): [up to, rate, amount to deduct].
    'ir_brackets' => [
        [40000 / 12, 0.00, 0],
        [60000 / 12, 0.10, 4000 / 12],
        [80000 / 12, 0.20, 10000 / 12],
        [100000 / 12, 0.30, 18000 / 12],
        [180000 / 12, 0.34, 22000 / 12],
        [PHP_FLOAT_MAX, 0.37, 27400 / 12],
    ],

    // Family deduction from the IR: per dependent (spouse if married, children), capped.
    'family_deduction_per_person' => 500 / 12,
    'family_deduction_max_persons' => 6,

    /*
    | What changed since, by the year it applies from (income earned from 1 January
    | of that year). The amounts to deduct are not in the law: they follow from the
    | brackets (PayrollRatesTest checks that the tax never jumps between two of them).
    */
    'years' => [
        // Loi de finances 2026, CGI art. 74-I (circular n° 737): 600 DH per dependent, 3 600 at most.
        2026 => [
            'family_deduction_per_person' => 600 / 12,
        ],

        // Loi de finances 2027 n° 60-26 (Bulletin officiel n° 7568 bis, 11 December 2026):
        // art. 59-I (45 % for everyone, 35 000 at most), art. 74-I (700 DH, 4 200 at most)
        // and art. 247-XXXXVII (a barème per year until 2030, then the one of art. 73-I).
        2027 => [
            'professional_expenses' => ['threshold_monthly' => 6500, 'low_rate' => 0.45, 'high_rate' => 0.45, 'cap_monthly' => 35000 / 12],
            'family_deduction_per_person' => 700 / 12,
            'ir_brackets' => [
                [60000 / 12, 0.00, 0],
                [80000 / 12, 0.10, 6000 / 12],
                [100000 / 12, 0.20, 14000 / 12],
                [180000 / 12, 0.34, 28000 / 12],
                [PHP_FLOAT_MAX, 0.37, 33400 / 12],
            ],
        ],
        2028 => [
            'ir_brackets' => [
                [60000 / 12, 0.00, 0],
                [100000 / 12, 0.10, 6000 / 12],
                [200000 / 12, 0.25, 21000 / 12],
                [PHP_FLOAT_MAX, 0.37, 45000 / 12],
            ],
        ],
        2029 => [
            'ir_brackets' => [
                [60000 / 12, 0.00, 0],
                [130000 / 12, 0.10, 6000 / 12],
                [200000 / 12, 0.20, 19000 / 12],
                [PHP_FLOAT_MAX, 0.35, 49000 / 12],
            ],
        ],
        2030 => [
            'ir_brackets' => [
                [60000 / 12, 0.00, 0],
                [150000 / 12, 0.10, 6000 / 12],
                [200000 / 12, 0.20, 21000 / 12],
                [PHP_FLOAT_MAX, 0.30, 41000 / 12],
            ],
        ],
        2031 => [
            'ir_brackets' => [
                [60000 / 12, 0.00, 0],
                [150000 / 12, 0.10, 6000 / 12],
                [500000 / 12, 0.20, 21000 / 12],
                [PHP_FLOAT_MAX, 0.30, 71000 / 12],
            ],
        ],
    ],
];
