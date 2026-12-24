<?php

namespace App\Services;

use App\Models\PersonalDataAccess;
use App\Support\AuditCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The access log as an Excel workbook (T3): the entries, then a sheet with the
 * check's result and the last entry's hash. A file kept by the company proves
 * later that the log up to that entry was not rewritten.
 */
class AuditLogWorkbook
{
    /** Beyond this, the file takes too much memory: shorten the period. */
    public const MAX_ROWS = 5_000;

    /**
     * @param  Collection<int, PersonalDataAccess>  $entries
     * @return string Path of a temporary .xlsx file
     */
    public function toXlsx(Collection $entries, AuditCheck $check, string $companyName, string $scope): string
    {
        $spreadsheet = new Spreadsheet;
        $exported = $this->date(now());

        $log = $spreadsheet->getActiveSheet()->setTitle('Journal');
        $this->title($log, "Journal des accès aux données personnelles — {$companyName}", "{$scope}. {$entries->count()} entrée(s). Heure du Maroc. Exporté le {$exported}.");
        $this->row($log, 4, ['N°', 'Date', 'Par', 'Données de', 'Action', 'Détail', 'Adresse IP', 'Empreinte']);
        $log->getStyle('A4:H4')->getFont()->setBold(true);
        $log->getStyle('A4:H4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
        foreach ($entries->values() as $index => $entry) {
            $this->row($log, 5 + $index, [
                $entry->number, $this->date($entry->created_at), $entry->actorName(), $entry->subjectName() ?? '',
                $entry->actionLabel(), $entry->detail ?? '', $entry->ip ?? '', $entry->hash,
            ]);
        }
        foreach (['A' => 8, 'B' => 20, 'C' => 26, 'D' => 26, 'E' => 44, 'F' => 60, 'G' => 18, 'H' => 68] as $column => $width) {
            $log->getColumnDimension($column)->setWidth($width);
        }
        $log->freezePane('A5');

        $proof = $spreadsheet->createSheet()->setTitle('Vérification');
        $this->title($proof, 'Vérification du journal', 'Tout le journal est vérifié, pas seulement les entrées exportées.');
        $rows = [
            ['Résultat', $check->message()],
            ['Vérifié le', $exported],
            [$check->intact() ? 'Dernière entrée' : 'Dernière entrée valide', $check->count === 0 ? '—' : 'N° '.$check->count],
            ['Empreinte de cette entrée', $check->lastHash ?? '—'],
        ];
        if ($check->sealedCount > 0) {
            $rows[] = ['Entrées antérieures au scellement', "Les {$check->sealedCount} première(s) entrée(s) ont été scellées le ".$this->date(Carbon::parse($check->startedAt, 'UTC')).' : leur intégrité est garantie depuis cette date.'];
        }
        $rows[] = ['Comment s\'en servir', 'Chaque entrée est liée à la précédente par une empreinte. Gardez ce fichier : si l\'empreinte de cette même entrée change un jour dans le journal, il a été réécrit.'];
        foreach ($rows as $index => $values) {
            $this->row($proof, 4 + $index, $values);
        }
        $last = 3 + count($rows);
        $proof->getStyle("A4:A{$last}")->getFont()->setBold(true);
        $proof->getStyle("A4:B{$last}")->getAlignment()->setWrapText(true)->setVertical('top');
        $proof->getColumnDimension('A')->setWidth(34);
        $proof->getColumnDimension('B')->setWidth(80);

        $spreadsheet->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'acces');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    public static function fileName(): string
    {
        return 'journal-acces-'.now(config('conge.reminders.timezone'))->format('Y-m-d').'.xlsx';
    }

    private function title(Worksheet $sheet, string $title, string $subtitle): void
    {
        $this->row($sheet, 1, [$title]);
        $this->row($sheet, 2, [$subtitle]);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setItalic(true);
    }

    /**
     * Texts are written as texts: a file name starting with "=" stays a name, never a formula.
     *
     * @param  list<int|string>  $values
     */
    private function row(Worksheet $sheet, int $row, array $values): void
    {
        foreach ($values as $index => $value) {
            $sheet->setCellValueExplicit([$index + 1, $row], $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    }

    private function date(\DateTimeInterface $date): string
    {
        return Carbon::instance($date)->setTimezone(config('conge.reminders.timezone'))->format('d/m/Y H:i:s');
    }
}
