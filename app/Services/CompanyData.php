<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * All of a company's data at once (8.36): every table with a company_id plus
 * its uploaded files (companies/{id}/ on the uploads disk). Exported as a ZIP
 * for its Administrateur; deleted when the closed account's time is up.
 *
 * The tables are read from the database itself, so a new company-owned table
 * is exported and deleted without changing this class.
 */
class CompanyData
{
    public const DISK = 'uploads';

    /** Columns never exported: passwords, tokens, two-factor secrets. */
    private const SECRET = '/password|token|secret|two_factor/i';

    /** @return list<string> The tables holding company-owned rows. */
    public function tables(): array
    {
        // MySQL also lists other databases' tables: same names, read here in this one.
        return collect(Schema::getTables())
            ->pluck('name')->unique()
            ->filter(fn (string $table) => Schema::hasColumn($table, 'company_id'))
            ->sort()->values()->all();
    }

    /** Builds the ZIP in a temporary file and returns its path (the caller deletes it). */
    public function export(Company $company): string
    {
        $path = tempnam(sys_get_temp_dir(), 'export-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create {$path}.");
        }

        $counts = [];
        foreach ($this->tables() as $table) {
            $counts[$table] = $this->addTable($zip, $company, $table);
        }

        $disk = Storage::disk(self::DISK);
        $files = $disk->allFiles($this->folder($company));
        foreach ($files as $file) {
            $zip->addFromString('fichiers/'.substr($file, strlen($this->folder($company)) + 1), (string) $disk->get($file));
        }

        $zip->addFromString('LISEZMOI.txt', $this->readme($company, $counts, count($files)));
        $zip->close();

        return $path;
    }

    public function fileName(Company $company): string
    {
        return 'donnees-'.$company->slug.'-'.today()->format('Y-m-d').'.zip';
    }

    /**
     * Deletes everything the company owns (8.36), except the platform's
     * invoices to it: rows of every company table, what hangs on its accounts
     * (sessions, notifications, reset and invitation links) and its files.
     */
    public function delete(Company $company): void
    {
        $users = DB::table('users')->where('company_id', $company->id);
        $ids = (clone $users)->pluck('id');
        $emails = (clone $users)->pluck('email');

        Schema::withoutForeignKeyConstraints(function () use ($company, $ids, $emails) {
            DB::transaction(function () use ($company, $ids, $emails) {
                DB::table('sessions')->whereIn('user_id', $ids)->delete();
                DB::table('notifications')->where('notifiable_type', \App\Models\User::class)->whereIn('notifiable_id', $ids)->delete();
                DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
                DB::table('invitation_tokens')->whereIn('email', $emails)->delete();

                foreach ($this->tables() as $table) {
                    if ($table !== (new Invoice)->getTable()) {
                        DB::table($table)->where('company_id', $company->id)->delete();
                    }
                }
            });
        });

        Storage::disk(self::DISK)->deleteDirectory($this->folder($company));
    }

    private function folder(Company $company): string
    {
        return 'companies/'.$company->id;
    }

    /** One CSV per table (UTF-8, opens in Excel); returns how many rows. */
    private function addTable(ZipArchive $zip, Company $company, string $table): int
    {
        $columns = array_values(array_filter(Schema::getColumnListing($table), fn (string $column) => ! preg_match(self::SECRET, $column)));
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $columns, ',', '"', '');

        $rows = 0;
        $query = DB::table($table)->where('company_id', $company->id)->select($columns);
        foreach ((in_array('id', $columns, true) ? $query->orderBy('id') : $query->orderBy($columns[0]))->cursor() as $row) {
            fputcsv($out, array_map(fn ($value) => is_bool($value) ? (int) $value : $value, array_values((array) $row)), ',', '"', '');
            $rows++;
        }

        rewind($out);
        $zip->addFromString("donnees/{$table}.csv", (string) stream_get_contents($out));
        fclose($out);

        return $rows;
    }

    /** @param  array<string, int>  $counts */
    private function readme(Company $company, array $counts, int $files): string
    {
        $lines = collect($counts)->map(fn (int $rows, string $table) => "  donnees/{$table}.csv : {$rows} ligne(s)")->implode("\n");

        return <<<TXT
        Export complet des données de {$company->name}
        Préparé le {$this->now()}.

        - donnees/ : une table par fichier CSV (UTF-8, séparateur virgule). Les mots de
          passe, jetons et secrets de connexion ne sont jamais exportés.
        - fichiers/ : les documents déposés (justificatifs, dossiers des employés,
          CV des candidats, logo) : {$files} fichier(s).

        Tables :
        {$lines}

        TXT;
    }

    private function now(): string
    {
        return now()->format('d/m/Y à H:i');
    }
}
