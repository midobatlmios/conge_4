<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\EmployeeImportRun;
use App\Support\CurrentCompany;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the files of Excel imports (T10), which hold personal data (CIN,
 * RIB…): those uploaded but never confirmed after a day, and the rejected
 * rows after EmployeeImportRun::KEEP_REJECTS_DAYS. The history keeps its counts.
 */
class PruneImports extends Command
{
    protected $signature = 'imports:prune';

    protected $description = 'Delete old files of Excel imports (never confirmed, or rejected rows)';

    public function handle(CurrentCompany $current): int
    {
        // From before multi-company.
        $deleted = $this->deleteUnconfirmed(EmployeeImportRun::DIRECTORY);

        // Suspended companies too: their files age the same.
        foreach (Company::query()->orderBy('id')->get() as $company) {
            $deleted += $current->run($company, fn () => $this->deleteUnconfirmed($current->storagePath(EmployeeImportRun::DIRECTORY)) + $this->deleteRejects());
        }

        $this->line("{$deleted} fichier(s) supprimé(s)");

        return self::SUCCESS;
    }

    /** Files directly in $directory: the rejected rows are in a folder below. */
    private function deleteUnconfirmed(string $directory): int
    {
        $disk = Storage::disk(EmployeeImportRun::DISK);
        $old = array_filter($disk->files($directory), fn (string $file) => $disk->lastModified($file) < now()->subDay()->timestamp);
        $disk->delete($old);

        return count($old);
    }

    private function deleteRejects(): int
    {
        $runs = EmployeeImportRun::whereNotNull('rejects_path')->where('created_at', '<', now()->subDays(EmployeeImportRun::KEEP_REJECTS_DAYS))->get();
        foreach ($runs as $run) {
            Storage::disk(EmployeeImportRun::DISK)->delete((string) $run->rejects_path);
            $run->update(['rejects_path' => null]);
        }

        return $runs->count();
    }
}
