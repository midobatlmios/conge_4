<?php

namespace App\Services;

use App\Models\PrivacyAcceptance;
use App\Models\PrivacyNotice;
use App\Models\ProcessingActivity;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The register of processing activities as an Excel workbook (T4), with the
 * versions of the notice and who accepted which.
 */
class ProcessingRegisterWorkbook
{
    /** @return string Path of a temporary .xlsx file */
    public function toXlsx(): string
    {
        $workbook = new Spreadsheet;
        $workbook->removeSheetByIndex(0);

        $this->sheet($workbook, 'Registre', [
            'Traitement' => 30, 'Finalité' => 45, 'Base légale' => 35, 'Personnes concernées' => 28, 'Données' => 45, 'Données sensibles' => 12,
            'Destinataires' => 40, 'Conservation' => 40, 'Sécurité' => 45, 'Transferts hors du Maroc' => 30, 'N° de récépissé CNDP' => 20, 'Demandé le' => 14,
        ], ProcessingActivity::register()->map(fn (ProcessingActivity $a) => [
            $a->name, $a->purpose, $a->legal_basis, $a->people, $a->data, $a->isSensitive() ? 'Oui' : 'Non',
            $a->recipientsText(), $a->retentionText(), $a->security, $a->transfers ?? '', $a->cndp_number ?? '', $a->cndp_filed_on?->format('d/m/Y') ?? '',
        ])->values()->all());

        $this->sheet($workbook, 'Versions de la notice', ['Version' => 10, 'Depuis le' => 14, 'À relire par tous' => 16, 'Texte' => 120],
            PrivacyNotice::query()->orderBy('number')->get()->map(fn (PrivacyNotice $n) => [
                (string) $n->number, $n->created_at->format('d/m/Y'), $n->must_accept ? 'Oui' : 'Non', $this->text($n),
            ])->values()->all());

        $this->sheet($workbook, 'Acceptations', ['Employé' => 32, 'Version' => 10, 'Acceptée le' => 20],
            PrivacyAcceptance::query()->with('user:id,name')->orderByDesc('accepted_at')->orderBy('id')->get()->map(fn (PrivacyAcceptance $a) => [
                $a->user->name ?? '', (string) $a->notice_number, $a->accepted_at->setTimezone(config('conge.reminders.timezone'))->format('d/m/Y H:i'),
            ])->values()->all());

        $workbook->setActiveSheetIndex(0);
        $path = (string) tempnam(sys_get_temp_dir(), 'registre');
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        return $path;
    }

    private function text(PrivacyNotice $notice): string
    {
        return collect($notice->content)->map(fn (array $section) => $section['title']."\n".collect($section['blocks'])
            ->map(fn (array $block) => $block['text'] ?? '- '.implode("\n- ", $block['items'] ?? []))->implode("\n"))->implode("\n\n");
    }

    /**
     * Texts are written as texts: one starting with "=" is never a formula.
     *
     * @param  array<string, int>  $columns  Title and width
     * @param  list<list<string>>  $rows
     */
    private function sheet(Spreadsheet $workbook, string $title, array $columns, array $rows): void
    {
        $sheet = $workbook->createSheet()->setTitle($title);
        foreach ([array_keys($columns), ...$rows] as $r => $values) {
            foreach ($values as $c => $value) {
                $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING);
            }
        }
        foreach (array_values($columns) as $c => $width) {
            $sheet->getColumnDimensionByColumn($c + 1)->setWidth($width);
        }
        $sheet->getStyle($sheet->calculateWorksheetDimension())->getAlignment()->setWrapText(true)->setVertical('top');
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
    }
}
