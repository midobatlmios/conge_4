<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Services\Concerns\WritesTables;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** The yearly return as an Excel workbook, for the accountant: one line per person, and the IR month by month. */
class TaxReturnWorkbook
{
    use WritesTables;

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, float>  $withheld
     * @param  array<string, array<string, ?string>>  $payments
     * @return string Path of a temporary .xlsx file
     */
    public function toXlsx(int $year, array $lines, array $withheld, array $payments): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Traitements et salaires');
        $this->title($sheet, "Traitements et salaires {$year} — ".(CompanySetting::current()->name ?? config('app.name')),
            'Aide à la déclaration annuelle (état 9421), à partir des bulletins validés. Montants en DH. Exporté le '.now()->format('d/m/Y H:i').'.');
        $this->table($sheet, [
            'Matricule', 'Nom', 'Prénom', 'CIN', 'N° CNSS', 'Personnel', 'Mois payés', 'Brut versé', 'Exonéré', 'Brut imposable',
            'Frais professionnels', 'Cotisations (CNSS, AMO, retraite, assurance)', 'Net imposable', 'Charges de famille', 'IR retenu',
        ], array_map(fn (array $line) => [
            $line['matricule'] ?? '', $line['last_name'], $line['first_name'], $line['cin'] ?? '', $line['cnss_number'] ?? '',
            $line['trainee'] ? 'Stagiaire' : 'Permanent', $line['months'], $line['paid'], $line['exempt'], $line['gross'],
            $line['professional_expenses'], $line['contributions'], $line['taxable'], $line['family_deduction'], $line['ir'],
        ], $lines), totalsFrom: 7);

        $months = $spreadsheet->createSheet()->setTitle('IR par mois');
        $this->title($months, "IR retenu et versé en {$year}", 'À rapprocher des versements mensuels faits à la DGI.');
        $this->table($months, ['Mois', 'Versé le', 'IR retenu'], array_map(fn (string $month, float $ir) => [
            sprintf('%s/%d', $month, $year),
            filled($payments[$month]['paid_on'] ?? null) ? date('d/m/Y', strtotime($payments[$month]['paid_on'])) : '',
            $ir,
        ], array_keys($withheld), array_values($withheld)), totalsFrom: 2);

        $spreadsheet->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'ir');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }
}
