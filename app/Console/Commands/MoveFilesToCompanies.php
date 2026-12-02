<?php

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\CompanySetting;
use App\Models\DemandeDocument;
use App\Models\EmployeeDocument;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Multi-company, 8.21: moves files uploaded before multi-company
 * ("documents/…", "employee-documents/…", "candidates/…", "company/…") to their
 * company's folder ("companies/{id}/…") and updates the path on the record.
 *
 * Until it has run, the old paths keep working: every record keeps the path
 * of its own file. Safe to run more than once: files already in a company
 * folder are left alone, and a record is only updated once its file is moved.
 */
class MoveFilesToCompanies extends Command
{
    protected $signature = 'files:move-to-companies {--dry-run : List what would move without moving anything}';

    protected $description = 'Move files uploaded before multi-company into companies/{id}/ folders';

    /** Each kind of file: model, disk, column holding the path. */
    private const KINDS = [
        'Justificatifs de congé' => [DemandeDocument::class, DemandeDocument::DISK, 'path'],
        'Dossiers des employés' => [EmployeeDocument::class, EmployeeDocument::DISK, 'path'],
        'CV des candidats' => [Candidate::class, Candidate::DISK, 'cv_path'],
        'Logos' => [CompanySetting::class, CompanySetting::DISK, 'logo_path'],
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        foreach (self::KINDS as $label => [$model, $disk, $column]) {
            $counts = ['moved' => 0, 'missing' => 0];

            // Every company at once: the path says nothing about who is signed in.
            $model::withoutGlobalScopes()
                ->whereNotNull($column)
                ->where($column, 'not like', 'companies/%')
                ->eachById(function (Model $record) use ($disk, $column, $dryRun, &$counts) {
                    $old = $record->{$column};
                    $new = "companies/{$record->company_id}/{$old}";

                    if (! Storage::disk($disk)->exists($old)) {
                        $counts['missing']++;

                        return;
                    }
                    if (! $dryRun) {
                        Storage::disk($disk)->move($old, $new);
                        // No model events: moving a file is not a change to log.
                        $record->newQueryWithoutScopes()->whereKey($record->getKey())->update([$column => $new]);
                    }
                    $counts['moved']++;
                });

            $rows[] = [$label, $counts['moved'], $counts['missing']];
        }

        $this->table(['Fichiers', $dryRun ? 'À déplacer' : 'Déplacés', 'Introuvables (laissés tels quels)'], $rows);
        if ($dryRun) {
            $this->line('Rien n\'a été déplacé. Relancez sans --dry-run pour déplacer.');
        }

        return self::SUCCESS;
    }
}
