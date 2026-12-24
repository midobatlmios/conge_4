<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PersonalDataAccess;
use App\Models\TaxReturn;
use App\Models\User;
use App\Services\AnnualTaxReturn;
use App\Services\TaxReturnWorkbook;
use App\Services\TaxReturnXml;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Yearly tax return on salaries (roadmap 7.4, état 9421): RH, Paie and Admin
 * check the figures of the validated payslips, enter the tax office's codes and
 * the monthly payments, and download the Excel and Simpl-IR files. Employees
 * download their own yearly summary once the year is complete.
 */
class TaxReturnController extends Controller
{
    public function __construct(private readonly AnnualTaxReturn $annual) {}

    public function index(Request $request, TaxReturnXml $xml): Response
    {
        $year = $this->year($request);
        $payslips = $this->annual->payslips($year);
        $lines = $this->annual->lines($payslips);
        $return = TaxReturn::forYear($year);

        return Inertia::render('Admin/TaxReturn', [
            'year' => $year,
            'years' => $this->years()->push($year)->unique()->sortDesc()->values(),
            // Filed before 1 March of the following year.
            'deadline' => ($year + 1).'-03-01',
            'lines' => collect($lines)->map(fn (array $line) => collect($line)->only([
                'user_id', 'trainee', 'last_name', 'first_name', 'months', 'paid', 'exempt', 'gross', 'professional_expenses', 'contributions', 'taxable', 'ir',
            ])),
            'rates' => collect($lines)->where('trainee', false)->pluck('expenses_rate')->unique()->sort()->values(),
            'withheld' => $this->annual->withheldByMonth($payslips),
            'gaps' => $this->annual->gaps($year, $lines),
            'missingForXml' => $xml->missing($return, $lines),
            'details' => [
                ...$return->only(['commune_code', 'business_tax_id', 'payment_method', 'filed_reference']),
                'rate_codes' => (object) ($return->rate_codes ?? []),
                'payments' => (object) ($return->payments ?? []),
                'filed_on' => $return->filed_on?->toDateString(),
            ],
            'methods' => TaxReturn::METHODS,
        ]);
    }

    /** The codes, the monthly payments and the filing. */
    public function update(Request $request, int $year): RedirectResponse
    {
        $validated = $request->validate([
            'commune_code' => ['nullable', 'string', 'max:20'],
            'business_tax_id' => ['nullable', 'string', 'max:20'],
            'rate_codes' => ['array'],
            'rate_codes.*' => ['nullable', 'string', 'max:20'],
            'payment_method' => ['required', Rule::in(array_keys(TaxReturn::METHODS))],
            'payments' => ['array:'.implode(',', array_map(fn (int $month) => sprintf('%02d', $month), range(1, 12)))],
            'payments.*' => ['array:paid_on,reference,receipt'],
            'payments.*.paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payments.*.reference' => ['nullable', 'string', 'max:60'],
            'payments.*.receipt' => ['nullable', 'string', 'max:60'],
            'filed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'filed_reference' => ['nullable', 'string', 'max:60'],
        ], [], [
            'commune_code' => 'code commune', 'business_tax_id' => 'identifiant de taxe professionnelle', 'rate_codes.*' => 'code du taux',
            'payment_method' => 'moyen de paiement', 'payments.*.paid_on' => 'date du versement', 'payments.*.reference' => 'référence',
            'payments.*.receipt' => 'n° de quittance', 'filed_on' => 'date de dépôt', 'filed_reference' => 'référence du dépôt',
        ]);

        TaxReturn::updateOrCreate(['year' => $year], $validated);

        return back()->with('success', 'Déclaration enregistrée.');
    }

    public function xlsx(int $year, TaxReturnWorkbook $workbook): BinaryFileResponse
    {
        $payslips = $this->annual->payslips($year);
        $path = $workbook->toXlsx($year, $this->annual->lines($payslips), $this->annual->withheldByMonth($payslips), TaxReturn::forYear($year)->payments ?? []);

        return response()->download($path, "traitements-et-salaires-{$year}.xlsx")->deleteFileAfterSend();
    }

    /** The Simpl-IR file, to check on the portal before filing. */
    public function xml(int $year, TaxReturnXml $xml): HttpResponse
    {
        $payslips = $this->annual->payslips($year);
        $lines = $this->annual->lines($payslips);
        $return = TaxReturn::forYear($year);

        // The page lists what is missing.
        if ($xml->missing($return, $lines) !== []) {
            return redirect("/admin/declaration-ir?year={$year}")->with('error', 'Fichier impossible : complétez d’abord les informations manquantes.');
        }

        return response($xml->build($return, $lines, $this->annual->withheldByMonth($payslips)), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.TaxReturnXml::fileName($year).'"',
        ]);
    }

    /** Someone's yearly summary, for RH, Paie and Admin. */
    public function summary(Request $request, int $year, User $user): HttpResponse
    {
        $payslips = $this->annual->payslips($year, $user);
        abort_if($payslips->isEmpty(), 404);
        PersonalDataAccess::record($request->user(), $user, 'income_summary', (string) $year);

        return $this->summaryPdf($year, $payslips);
    }

    /** One's own, for the years listed by completeYears(). */
    public function ownSummary(Request $request, int $year): HttpResponse
    {
        abort_unless(in_array($year, self::completeYears($request->user()), true), 404);

        return $this->summaryPdf($year, $this->annual->payslips($year, $request->user()));
    }

    /** @return list<int> Past years where the person was paid and no payroll month is still open. */
    public static function completeYears(User $user): array
    {
        $open = PayrollRun::where('status', '!=', 'locked')->get()->map(fn (PayrollRun $run) => $run->month->year);

        return PayrollRun::where('status', 'locked')->whereHas('payslips', fn ($query) => $query->where('user_id', $user->id))->get()
            ->map(fn (PayrollRun $run) => $run->month->year)
            ->unique()
            ->filter(fn (int $year) => $year < today()->year && ! $open->contains($year))
            ->sortDesc()->values()->all();
    }

    /** @param  Collection<int, Payslip>  $payslips */
    private function summaryPdf(int $year, Collection $payslips): HttpResponse
    {
        $company = CompanySetting::current();
        $employee = $payslips->last()->figures['employee'];

        return Pdf::loadView('pdf.income-summary', [
            'year' => $year,
            'employee' => $employee,
            'payslips' => $payslips,
            'company' => $company->only(CompanySetting::FIELDS),
            'logo' => $company->logoDataUri(),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)
            ->download("recapitulatif-{$year}-".str($employee['name'])->slug().'.pdf');
    }

    /** The year asked for; by default the one to file next (last year until the end of February). */
    private function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2000 && $year <= today()->year ? $year : (today()->month <= 2 ? today()->year - 1 : today()->year);
    }

    /** @return Collection<int, int> Years with a validated month. */
    private function years(): Collection
    {
        // pluck(), not get()->map(): with no month yet, that stays an Eloquent collection, whose unique() only takes models.
        return PayrollRun::where('status', 'locked')->pluck('month')->map(fn ($month) => $month->year);
    }
}
