<?php

namespace App\Services\Concerns;

use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** A titled table with a total line, as in the payroll workbooks. */
trait WritesTables
{
    private function title(Worksheet $sheet, string $title, string $subtitle): void
    {
        $sheet->setCellValue('A1', $title);
        $sheet->setCellValue('A2', $subtitle);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setItalic(true);
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @param  int  $totalsFrom  0-based index of the first column summed in the total line
     */
    private function table(Worksheet $sheet, array $headings, array $rows, int $totalsFrom): void
    {
        $last = $this->column(count($headings) - 1);
        $sheet->fromArray($headings, null, 'A4');
        $sheet->getStyle("A4:{$last}4")->getFont()->setBold(true);
        $sheet->getStyle("A4:{$last}4")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
        $sheet->fromArray($rows, null, 'A5', true);

        $totalRow = 5 + count($rows);
        $sheet->setCellValue("A{$totalRow}", 'Total');
        for ($i = $totalsFrom; $i < count($headings); $i++) {
            $col = $this->column($i);
            $sheet->setCellValue("{$col}{$totalRow}", $rows === [] ? 0 : "=SUM({$col}5:{$col}".($totalRow - 1).')');
        }
        $sheet->getStyle("A{$totalRow}:{$last}{$totalRow}")->getFont()->setBold(true);
        $sheet->getStyle("C5:{$last}{$totalRow}")->getNumberFormat()->setFormatCode('#,##0.00');

        for ($i = 0; $i < count($headings); $i++) {
            $sheet->getColumnDimension($this->column($i))->setAutoSize(true);
        }
        $sheet->freezePane('C5');
    }

    private function column(int $index): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);
    }
}
