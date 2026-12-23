<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\CurrentCompany;
use App\Support\PayrollRates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's payroll rates (Administrateur only): CNSS, AMO, employer
 * contributions, frais professionnels, IR brackets, seniority, overtime and
 * work on public holidays.
 *
 * Shown as the law states them (percentages, annual IR amounts) and stored as
 * PayslipCalculator uses them (fractions, monthly amounts). One page per year:
 * a change applies from that year on (see PayrollRates), to payslips prepared
 * or recalculated afterwards; locked months keep their figures.
 */
class PayrollRatesController extends Controller
{
    private const EMPLOYER = ['cnss', 'family', 'training', 'amo'];

    public function edit(Request $request, PayrollRates $rates): Response
    {
        $years = PayrollRates::years();
        $year = in_array($request->integer('year'), $years, true) ? $request->integer('year') : today()->year;
        $r = $rates->forYear($year);

        return Inertia::render('Admin/PayrollRates', [
            'years' => $years,
            'rates' => [
                'year' => $year,
                'monthly_hours' => $r['monthly_hours'],
                'days_per_month' => $r['days_per_month'],
                'cnss_employee_rate' => self::percent($r['cnss_employee_rate']),
                'cnss_ceiling' => $r['cnss_ceiling'],
                'amo_employee_rate' => self::percent($r['amo_employee_rate']),
                'employer' => collect(self::EMPLOYER)->map(fn (string $key) => [
                    'key' => $key,
                    'label' => $r['employer'][$key]['label'],
                    'capped' => $r['employer'][$key]['capped'],
                    'rate' => self::percent($r['employer'][$key]['rate']),
                ])->all(),
                'professional_threshold' => $r['professional_expenses']['threshold_monthly'],
                'professional_low_rate' => self::percent($r['professional_expenses']['low_rate']),
                'professional_high_rate' => self::percent($r['professional_expenses']['high_rate']),
                'professional_cap_annual' => round($r['professional_expenses']['cap_monthly'] * 12, 2),
                'ir_brackets' => collect($r['ir_brackets'])->map(fn (array $b) => [
                    // The last bracket has no upper limit.
                    'upper_annual' => $b[0] >= PHP_FLOAT_MAX / 2 ? null : round($b[0] * 12, 2),
                    'rate' => self::percent($b[1]),
                    'deduction_annual' => round($b[2] * 12, 2),
                ])->values()->all(),
                'family_deduction_annual' => round($r['family_deduction_per_person'] * 12, 2),
                'family_deduction_max_persons' => $r['family_deduction_max_persons'],
                'seniority' => collect($r['seniority'])->map(fn (float $rate, int|string $years) => ['years' => (int) $years, 'rate' => self::percent($rate)])
                    ->sortBy('years')->values()->all(),
                'holiday_work_factor' => $r['holiday_work_rate'],
                'overtime' => collect($r['overtime_rates'])->map(fn (float $factor, int|string $majoration) => ['majoration' => (string) $majoration, 'factor' => $factor])
                    ->values()->all(),
            ],
        ]);
    }

    public function update(Request $request, CurrentCompany $current, PayrollRates $rates): RedirectResponse
    {
        $percent = ['required', 'numeric', 'min:0', 'max:100'];
        $amount = ['required', 'numeric', 'min:0', 'max:100000000'];

        $request->validate([
            'year' => ['required', 'integer', Rule::in(PayrollRates::years())],
            'monthly_hours' => ['required', 'integer', 'min:1', 'max:400'],
            'days_per_month' => ['required', 'integer', 'min:1', 'max:31'],
            'cnss_employee_rate' => $percent,
            'cnss_ceiling' => $amount,
            'amo_employee_rate' => $percent,
            'employer' => ['required', 'array:'.implode(',', self::EMPLOYER)],
            'employer.*' => $percent,
            'professional_threshold' => $amount,
            'professional_low_rate' => $percent,
            'professional_high_rate' => $percent,
            'professional_cap_annual' => $amount,
            'ir_brackets' => ['required', 'array', 'min:2', 'max:12'],
            'ir_brackets.*.upper_annual' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'ir_brackets.*.rate' => $percent,
            'ir_brackets.*.deduction_annual' => $amount,
            'family_deduction_annual' => $amount,
            'family_deduction_max_persons' => ['required', 'integer', 'min:0', 'max:20'],
            'seniority' => ['required', 'array', 'max:10'],
            'seniority.*.years' => ['required', 'integer', 'min:1', 'max:50', 'distinct'],
            'seniority.*.rate' => $percent,
            'overtime' => ['required', 'array'],
            'overtime.*.majoration' => ['required', 'in:25,50,100'],
            'overtime.*.factor' => ['required', 'numeric', 'min:1', 'max:5'],
            'holiday_work_factor' => ['required', 'numeric', 'min:0', 'max:5'],
        ], [], [
            'cnss_employee_rate' => 'taux CNSS salarié', 'cnss_ceiling' => 'plafond CNSS', 'amo_employee_rate' => 'taux AMO salarié',
            'ir_brackets' => 'barème IR', 'seniority' => 'prime d\'ancienneté',
            'holiday_work_factor' => 'jour férié travaillé',
        ]);

        $brackets = array_values($request->input('ir_brackets'));
        validator($request->all())->after(function (Validator $validator) use ($brackets) {
            // Upper limits rise from one bracket to the next; only the last one is open.
            $previous = 0.0;
            foreach ($brackets as $i => $bracket) {
                $last = $i === array_key_last($brackets);
                $upper = $bracket['upper_annual'];
                if ($last !== ($upper === null) || (! $last && (float) $upper <= $previous)) {
                    $validator->errors()->add('ir_brackets', 'Barème IR : les plafonds doivent augmenter d\'une tranche à l\'autre, et seule la dernière tranche n\'a pas de plafond.');

                    return;
                }
                $previous = (float) $upper;
            }
        })->validate();

        $year = $request->integer('year');
        $stored = $rates->forYear($year);
        PayrollRates::store(Company::query()->findOrFail($current->idOrFail()), $year, [
            ...$stored,
            'monthly_hours' => (int) $request->input('monthly_hours'),
            'days_per_month' => (int) $request->input('days_per_month'),
            'cnss_employee_rate' => self::fraction($request->input('cnss_employee_rate')),
            'cnss_ceiling' => (float) $request->input('cnss_ceiling'),
            'amo_employee_rate' => self::fraction($request->input('amo_employee_rate')),
            'employer' => collect($stored['employer'])
                ->map(fn (array $item, string $key) => [...$item, 'rate' => self::fraction($request->input("employer.{$key}", $item['rate'] * 100))])
                ->all(),
            'professional_expenses' => [
                'threshold_monthly' => (float) $request->input('professional_threshold'),
                'low_rate' => self::fraction($request->input('professional_low_rate')),
                'high_rate' => self::fraction($request->input('professional_high_rate')),
                'cap_monthly' => (float) $request->input('professional_cap_annual') / 12,
            ],
            'ir_brackets' => array_map(fn (array $b) => [
                $b['upper_annual'] === null ? PHP_FLOAT_MAX : (float) $b['upper_annual'] / 12,
                self::fraction($b['rate']),
                (float) $b['deduction_annual'] / 12,
            ], $brackets),
            'family_deduction_per_person' => (float) $request->input('family_deduction_annual') / 12,
            'family_deduction_max_persons' => (int) $request->input('family_deduction_max_persons'),
            // Highest seniority first, as PayslipCalculator expects.
            'seniority' => collect($request->input('seniority'))->sortByDesc('years')
                ->mapWithKeys(fn (array $s) => [(int) $s['years'] => self::fraction($s['rate'])])->all(),
            'overtime_rates' => collect($request->input('overtime'))
                ->mapWithKeys(fn (array $o) => [(string) $o['majoration'] => (float) $o['factor']])->all(),
            'holiday_work_rate' => (float) $request->input('holiday_work_factor'),
        ]);

        return back()->with('success', __('Taux de paie :year enregistrés. Les bulletins préparés ou recalculés à partir de maintenant les utilisent.', ['year' => $year]));
    }

    private static function percent(float|int $fraction): float
    {
        return round($fraction * 100, 4);
    }

    private static function fraction(mixed $percent): float
    {
        return round((float) $percent / 100, 6);
    }
}
