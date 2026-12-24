<?php

namespace App\Services;

use App\Enums\ContractType;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\Role;
use App\Enums\StaffCategory;
use App\Http\Requests\Admin\UpdateEmployeeProfileRequest;
use App\Models\Department;
use App\Models\EmployeeProfile;
use App\Models\EmploymentContract;
use App\Models\PersonalDataAccess;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Support\LeaveRules;
use BackedEnum;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Imports employees from an Excel file (one row per employee): account and
 * record, personal data, and their current contract. check() is the dry run:
 * it reads the file, saves nothing and gives every row one outcome (create,
 * update, unchanged, rejected). import() saves exactly that, in one
 * transaction, leaving the rejected rows out. An employee already in the app
 * (same e-mail, or same matricule) is updated: filled cells overwrite, empty
 * cells change nothing, and a row that changes nothing writes nothing, so the
 * same file can be imported again.
 *
 * @phpstan-type Problem array{key: string, value: string, message: string}
 */
class EmployeeImport
{
    /** Columns of the template: key => [heading, required, hint]. */
    public const COLUMNS = [
        'name' => ['Nom complet', true, 'Prénom et nom'],
        'email' => ['E-mail professionnel', true, 'Identifiant de connexion, unique'],
        'hire_date' => ["Date d'embauche", true, 'JJ/MM/AAAA'],
        'matricule' => ['Matricule', false, 'Unique'],
        'department' => ['Département', false, "Créé s'il n'existe pas encore"],
        'job_title' => ['Poste', false, ''],
        'manager' => ['Responsable', false, 'E-mail ou matricule du responsable (dans l\'application ou dans ce fichier)'],
        'gender' => ['Genre', false, 'Homme / Femme'],
        'birth_date' => ['Date de naissance', false, 'JJ/MM/AAAA'],
        'birth_place' => ['Lieu de naissance', false, ''],
        'cin' => ['CIN', false, 'Ex. : AB123456'],
        'cnss_number' => ['N° CNSS', false, '9 chiffres'],
        'marital_status' => ['Situation familiale', false, 'Célibataire / Marié(e) / Divorcé(e) / Veuf(ve)'],
        'children_count' => ['Enfants à charge', false, 'Nombre'],
        'address' => ['Adresse', false, ''],
        'city' => ['Ville', false, ''],
        'personal_phone' => ['Téléphone personnel', false, ''],
        'personal_email' => ['E-mail personnel', false, ''],
        'bank_name' => ['Banque', false, ''],
        'rib' => ['RIB', false, '24 chiffres, cellule au format texte'],
        'emergency_contact_name' => ["Contact d'urgence", false, 'Nom'],
        'emergency_contact_relation' => ['Lien de parenté', false, ''],
        'emergency_contact_phone' => ["Téléphone d'urgence", false, ''],
        'contract_type' => ['Type de contrat', false, 'CDI / CDD / ANAPEC / Stage'],
        'contract_category' => ['Catégorie', false, 'Cadre / Employé / Ouvrier'],
        'contract_start' => ['Début du contrat', false, "Par défaut : date d'embauche"],
        'contract_end' => ['Fin du contrat', false, 'Obligatoire sauf pour un CDI'],
        'gross_salary' => ['Salaire brut mensuel', false, 'En DH'],
        // Opening balance (9.6), for a company that starts during the year.
        'opening_carried_days' => ['Report année précédente (jours)', false, "Jours de l'an dernier encore dus le jour du passage. Comme tout report, ils expirent le 31 mars."],
        'opening_taken_days' => ['Congés déjà pris cette année (jours)', false, "Jours de congé annuel pris depuis le 1er janvier, avant l'application (pas ceux saisis dans l'application). Demi-journées : 2,5"],
    ];

    /** Columns read as dates; and identifiers that must stay text (long numbers). */
    private const DATES = ['hire_date', 'birth_date', 'contract_start', 'contract_end'];

    private const TEXT = ['cin', 'cnss_number', 'rib', 'personal_phone', 'emergency_contact_phone', 'matricule'];

    private const PROFILE = [
        'gender', 'birth_date', 'birth_place', 'cin', 'cnss_number', 'marital_status', 'children_count', 'address', 'city',
        'personal_phone', 'personal_email', 'bank_name', 'rib', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
    ];

    private const CONTRACT = ['contract_type', 'contract_category', 'contract_start', 'contract_end', 'gross_salary'];

    private const OPENING = ['opening_carried_days', 'opening_taken_days'];

    public const MAX_ROWS = 500;

    /** What an identifier typed as a number becomes: Excel has already rounded it. */
    private const ROUNDED = '#NOMBRE';

    // ------------------------------------------------------------------ template

    /** @return string Path of the template (.xlsx): an empty "Employés" sheet, an example and instructions. */
    public function template(): string
    {
        $spreadsheet = new Spreadsheet;
        $this->employeesSheet($spreadsheet->getActiveSheet());
        $last = Coordinate::stringFromColumnIndex(count(self::COLUMNS));

        $example = $spreadsheet->createSheet()->setTitle('Exemple');
        $example->fromArray(array_map(fn (array $column) => $column[0], array_values(self::COLUMNS)), null, 'A1');
        $example->fromArray([[
            'Sara Bennani', 'sara.bennani@entreprise.ma', '01/09/2021', 'EMP-012', 'Commercial', 'Commerciale', 'mehdi.lahlou@entreprise.ma',
            'Femme', '14/05/1992', 'Rabat', 'AB123456', '123456789', 'Marié(e)', '1', '12 rue des Orangers', 'Casablanca',
            '06 12 34 56 78', 'sara@gmail.com', 'CIH Bank', '230780123456789012345623', 'Karim Bennani', 'Conjoint', '06 98 76 54 32',
            'CDI', 'Employé', '01/09/2021', '', '12500', '4', '7,5',
        ]], null, 'A2', true);
        $example->getStyle("A1:{$last}1")->getFont()->setBold(true);

        $help = $spreadsheet->createSheet()->setTitle("Mode d'emploi");
        $help->fromArray([['Colonne', 'Obligatoire', 'Contenu']], null, 'A1');
        $help->fromArray(array_map(fn (array $c) => [$c[0], $c[1] ? 'oui' : '', $c[2]], array_values(self::COLUMNS)), null, 'A2');
        $help->setCellValue('E1', 'Une ligne par employé, dans la feuille « Employés ». Un employé déjà présent (même e-mail ou même matricule) est mis à jour : les cellules remplies remplacent, les cellules vides ne changent rien. Le même fichier peut être importé plusieurs fois : ce qui est déjà à jour n\'est pas modifié. Les comptes créés reçoivent une invitation pour choisir leur mot de passe. Vous démarrez en cours d\'année ? Remplissez les deux dernières colonnes : l\'application ajoute les jours acquis depuis le 1er janvier (1,5 par mois, plus l\'ancienneté) et donne le bon solde à chacun.');
        $help->getStyle('A1:C1')->getFont()->setBold(true);
        foreach (['A' => 28, 'B' => 12, 'C' => 60] as $column => $width) {
            $help->getColumnDimension($column)->setWidth($width);
        }

        $spreadsheet->setActiveSheetIndex(0);
        $path = tempnam(sys_get_temp_dir(), 'modele');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    /** The « Employés » sheet: headings, text and date columns, lists of choices. */
    private function employeesSheet(Worksheet $sheet): void
    {
        $sheet->setTitle('Employés');
        $keys = array_keys(self::COLUMNS);
        $last = Coordinate::stringFromColumnIndex(count($keys));

        foreach ($keys as $i => $key) {
            [$heading, $required] = self::COLUMNS[$key];
            $column = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$column}1", $heading.($required ? ' *' : ''));
            $sheet->getColumnDimension($column)->setWidth(max(14, mb_strlen($heading) + 4));

            // Long identifiers typed as numbers would lose digits in Excel.
            if (in_array($key, self::TEXT, true)) {
                $sheet->getStyle("{$column}2:{$column}".(self::MAX_ROWS + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }
            if (in_array($key, self::DATES, true)) {
                $sheet->getStyle("{$column}2:{$column}".(self::MAX_ROWS + 1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }

            $choices = match ($key) {
                'gender' => 'Homme,Femme',
                'marital_status' => 'Célibataire,Marié(e),Divorcé(e),Veuf(ve)',
                'contract_type' => 'CDI,CDD,ANAPEC,Stage',
                'contract_category' => 'Cadre,Employé,Ouvrier',
                default => null,
            };
            if ($choices) {
                $validation = new DataValidation;
                $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setFormula1("\"{$choices}\"");
                $sheet->setDataValidation("{$column}2:{$column}".(self::MAX_ROWS + 1), $validation);
            }
        }

        $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');
        $sheet->getStyle('A1:C1')->getFill()->getStartColor()->setRGB('FDE68A');
        $sheet->freezePane('B2');
    }

    // ------------------------------------------------------------------ reading & checking

    /**
     * The dry run: reads the first sheet, checks every row and says what the
     * import would do with it. Nothing is saved.
     *
     * "errors" counts the rejected rows: read = creates + updates + unchanged + errors.
     *
     * @return array{rows: list<array<string, mixed>>, read: int, errors: int, creates: int, updates: int, unchanged: int, new_departments: list<string>, file_error: ?string}
     */
    public function check(string $path, User $actor): array
    {
        try {
            $rows = $this->read($path);
        } catch (\Throwable $e) {
            return $this->fileError("Le fichier n'a pas pu être lu : utilisez le modèle Excel (.xlsx).");
        }

        if (isset($rows['missing'])) {
            return $this->fileError('Colonnes obligatoires introuvables : '.implode(', ', $rows['missing']).'. Utilisez le modèle.');
        }
        if ($rows === []) {
            return $this->fileError('Aucun employé trouvé dans la première feuille.');
        }
        if (count($rows) > self::MAX_ROWS) {
            return $this->fileError('Au plus '.self::MAX_ROWS.' employés par fichier.');
        }

        $departments = Department::pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [Str::lower(trim($name)) => $id]);
        $people = User::with(['profile', 'contracts'])->get();
        $byEmail = $people->keyBy(fn (User $u) => Str::lower($u->email));
        $byMatricule = $people->whereNotNull('matricule')->keyBy(fn (User $u) => Str::lower($u->matricule));
        $inFile = ['email' => [], 'matricule' => [], 'cin' => [], 'person' => []];
        $checked = [];

        // References a manager can use: everyone in the app and every row of the file.
        $fileRefs = [];
        foreach ($rows as $row) {
            foreach (['email', 'matricule'] as $key) {
                if (filled($row['values'][$key] ?? null)) {
                    $fileRefs[Str::lower($row['values'][$key])] ??= $row['line'];
                }
            }
        }

        foreach ($rows as $row) {
            $v = $row['values'];
            $errors = [];
            $warnings = [];
            $email = Str::lower(trim((string) ($v['email'] ?? '')));
            $matricule = trim((string) ($v['matricule'] ?? ''));

            // Account and record.
            if (blank($v['name'] ?? null)) {
                $errors[] = $this->problem('name', $v, 'Nom complet manquant.');
            }
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = $this->problem('email', $v, 'E-mail professionnel manquant ou invalide.');
            } elseif (isset($inFile['email'][$email])) {
                $errors[] = $this->problem('email', $v, "E-mail déjà présent ligne {$inFile['email'][$email]}.");
            } elseif (! isset($byEmail[$email]) && User::withoutGlobalScope(CompanyScope::class)->where('email', $email)->exists()) {
                // An e-mail is unique across the platform; never say which company uses it.
                $errors[] = $this->problem('email', $v, 'Cet e-mail est déjà utilisé par un autre compte.');
            }
            $inFile['email'][$email] ??= $row['line'];

            $existing = $byEmail[$email] ?? ($matricule !== '' ? $byMatricule[Str::lower($matricule)] ?? null : null);
            if ($matricule === self::ROUNDED) {
                $errors[] = $this->rounded('matricule', $v);
            } elseif ($matricule !== '') {
                $owner = $byMatricule[Str::lower($matricule)] ?? null;
                if ($owner && $existing && ! $owner->is($existing)) {
                    $errors[] = $this->problem('matricule', $v, "Matricule {$matricule} déjà attribué à {$owner->name}.");
                }
                if (isset($inFile['matricule'][Str::lower($matricule)])) {
                    $errors[] = $this->problem('matricule', $v, "Matricule déjà présent ligne {$inFile['matricule'][Str::lower($matricule)]}.");
                }
                $inFile['matricule'][Str::lower($matricule)] ??= $row['line'];
            }
            // One row names them by e-mail, another by matricule: the second would overwrite the first.
            if ($existing && isset($inFile['person'][$existing->id]) && $errors === []) {
                $errors[] = $this->problem('email', $v, "Même employé que la ligne {$inFile['person'][$existing->id]} ({$existing->name}).");
            }
            if ($existing) {
                $inFile['person'][$existing->id] ??= $row['line'];
            }
            if ($existing && ! $actor->canManageAccount($existing)) {
                $errors[] = $this->problem('email', $v, "{$existing->name} a un compte {$existing->role->label()} : à modifier à la main par un administrateur.");
            }
            if ($existing?->anonymized_at) {
                $errors[] = $this->problem('email', $v, 'Ce compte a été anonymisé.');
            }

            $hireDate = $this->date($v['hire_date'] ?? null);
            if ($hireDate === false) {
                $errors[] = $this->problem('hire_date', $v, "Date d'embauche invalide (JJ/MM/AAAA).");
            } elseif ($hireDate === null && ! $existing?->hire_date) {
                $errors[] = $this->problem('hire_date', $v, "Date d'embauche manquante.");
            }

            $departmentName = trim((string) ($v['department'] ?? ''));
            $managerName = null;
            $managerId = null;
            $managerLine = null;
            if (filled($v['manager'] ?? null)) {
                $ref = Str::lower(trim((string) $v['manager']));
                $manager = $byEmail[$ref] ?? $byMatricule[$ref] ?? null;
                if ($ref === $email || ($matricule !== '' && $ref === Str::lower($matricule)) || ($existing && $manager?->is($existing))) {
                    $errors[] = $this->problem('manager', $v, 'Un employé ne peut pas être son propre responsable.');
                } elseif ($manager && ! $manager->isActive() && $existing?->manager_id !== $manager->id) {
                    $errors[] = $this->problem('manager', $v, "Le responsable {$manager->name} n'est plus actif.");
                } elseif ($manager) {
                    $managerName = $manager->name;
                    $managerId = $manager->id;
                } elseif (isset($fileRefs[$ref])) {
                    $managerName = 'ligne '.$fileRefs[$ref];
                    $managerLine = $fileRefs[$ref];
                } else {
                    $errors[] = $this->problem('manager', $v, "Responsable « {$v['manager']} » introuvable (e-mail ou matricule).");
                }
            }

            // Personal data, with the same rules as the employee page.
            [$profile, $profileErrors] = $this->profile($v, $existing);
            $errors = [...$errors, ...$profileErrors];
            if (isset($profile['cin'])) {
                $hash = EmployeeProfile::cinHash($profile['cin']);
                $owner = EmployeeProfile::where('cin_hash', $hash)->when($existing, fn ($q) => $q->where('user_id', '!=', $existing->id))->with('user:id,name')->first();
                if ($owner) {
                    $errors[] = $this->problem('cin', $v, "CIN déjà enregistrée pour {$owner->user->name}.");
                } elseif (isset($inFile['cin'][$hash])) {
                    $errors[] = $this->problem('cin', $v, "CIN déjà présente ligne {$inFile['cin'][$hash]}.");
                }
                $inFile['cin'][$hash] ??= $row['line'];
            }

            [$contract, $contractErrors] = $this->contract($v, $hireDate ?: $existing?->hire_date?->toDateString());
            $errors = [...$errors, ...$contractErrors];
            if ($contract && $existing?->contracts->isNotEmpty()) {
                if (! $existing->contracts->contains(fn (EmploymentContract $known) => $this->sameContract($known, $contract))) {
                    $warnings[] = 'A déjà un contrat : le contrat du fichier est ignoré (à modifier sur sa fiche).';
                }
                $contract = null;
            }

            [$opening, $openingErrors, $openingWarnings] = $this->opening($v, $existing, $hireDate ?: $existing?->hire_date?->toDateString());
            $errors = [...$errors, ...$openingErrors];
            $warnings = [...$warnings, ...$openingWarnings];

            $checked[] = [
                'line' => $row['line'],
                'values' => $v,
                'name' => trim((string) ($v['name'] ?? '')),
                'email' => $email,
                'action' => $existing ? 'update' : 'create',
                'existing' => $existing,
                'record' => array_filter([
                    'name' => trim((string) ($v['name'] ?? '')) ?: null,
                    'email' => $email ?: null,
                    'matricule' => $matricule ?: null,
                    'job_title' => trim((string) ($v['job_title'] ?? '')) ?: null,
                    'hire_date' => $hireDate ?: null,
                ], fn ($value) => $value !== null),
                'department' => $departmentName ?: null,
                'department_name' => $departmentName ?: null,
                'manager_id' => $managerId,
                'manager_line' => $managerLine,
                'manager_name' => $managerName,
                'profile' => $profile,
                'contract' => $contract,
                'opening' => $opening,
                'errors' => $errors,
                'warnings' => $warnings,
            ];
        }

        $checked = $this->rejectManagerProblems($checked, $people);

        $newDepartments = [];
        foreach ($checked as $i => $row) {
            $checked[$i] = $row = $this->withOutcome($row, $checked, $departments);
            if ($row['outcome'] !== 'rejected' && $row['department'] && ! isset($departments[Str::lower($row['department'])])) {
                // The first spelling found is the one created.
                $newDepartments[Str::lower($row['department'])] ??= $row['department'];
            }
        }

        $outcomes = array_count_values(array_column($checked, 'outcome'));

        return [
            'rows' => $checked,
            'read' => count($checked),
            'errors' => $outcomes['rejected'] ?? 0,
            'creates' => $outcomes['create'] ?? 0,
            'updates' => $outcomes['update'] ?? 0,
            'unchanged' => $outcomes['unchanged'] ?? 0,
            'new_departments' => array_values($newDepartments),
            'file_error' => null,
        ];
    }

    /**
     * What the page shows of a check: no personal data beyond the name and e-mail.
     *
     * @param  array<string, mixed>  $result  check()
     * @return array<string, mixed>
     */
    public function present(array $result): array
    {
        return [...$result, 'rows' => array_map(fn (array $row) => [
            ...array_intersect_key($row, array_flip(['line', 'name', 'email', 'outcome', 'department_name', 'manager_name', 'opening', 'warnings'])),
            'changes' => array_map(fn (string $key) => self::COLUMNS[$key][0], $row['changes']),
            'errors' => array_column($row['errors'], 'message'),
        ], $result['rows'])];
    }

    /**
     * Problems between rows: a manager who only exists in a rejected row
     * rejects their team too (nobody is saved without the manager asked for),
     * and managers who form a loop are rejected. Each rejection can cause
     * others, so this repeats until nothing changes.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<int, User>  $people
     * @return list<array<string, mixed>>
     */
    private function rejectManagerProblems(array $rows, Collection $people): array
    {
        $index = array_flip(array_column($rows, 'line'));
        $person = fn (array $row) => $row['existing'] ? 'u'.$row['existing']->id : 'l'.$row['line'];
        $current = $people->whereNotNull('manager_id')->mapWithKeys(fn (User $u) => ["u{$u->id}" => "u{$u->manager_id}"])->all();

        do {
            $rejected = [];
            $managers = $current;
            foreach ($rows as $i => $row) {
                if ($row['errors'] !== []) {
                    continue;
                }
                if ($row['manager_line'] && $rows[$index[$row['manager_line']]]['errors'] !== []) {
                    $rejected[$i] = "Responsable rejeté (ligne {$row['manager_line']}) : corrigez d'abord cette ligne.";
                } elseif ($row['manager_line']) {
                    $managers[$person($row)] = $person($rows[$index[$row['manager_line']]]);
                } elseif ($row['manager_id']) {
                    $managers[$person($row)] = 'u'.$row['manager_id'];
                }
            }

            foreach ($rows as $i => $row) {
                if ($row['errors'] !== [] || isset($rejected[$i]) || (! $row['manager_line'] && ! $row['manager_id'])) {
                    continue;
                }
                $start = $person($row);
                $seen = [];
                for ($at = $managers[$start] ?? null; $at !== null && $at !== $start && ! isset($seen[$at]); $at = $managers[$at] ?? null) {
                    $seen[$at] = true;
                }
                if ($at === $start) {
                    $rejected[$i] = "Les responsables forment une boucle autour de {$row['name']} : corrigez la colonne Responsable.";
                }
            }

            foreach ($rejected as $i => $message) {
                $rows[$i]['errors'][] = $this->problem('manager', $rows[$i]['values'], $message);
            }
        } while ($rejected !== []);

        return $rows;
    }

    /**
     * The row with its outcome, and for someone already in the app only the
     * values that differ. Values are compared once decrypted: Eloquent's
     * isDirty() calls every encrypted field changed while APP_PREVIOUS_KEYS is set.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $rows
     * @param  Collection<string, int>  $departments  Lower-case name => id.
     * @return array<string, mixed>
     */
    private function withOutcome(array $row, array $rows, Collection $departments): array
    {
        if ($row['errors'] !== []) {
            return [...$row, 'outcome' => 'rejected', 'changes' => []];
        }

        $existing = $row['existing'];
        if (! $existing) {
            return [...$row, 'outcome' => 'create', 'changes' => []];
        }

        // A manager named by a new e-mail or matricule from the file may already be the right person.
        if ($row['manager_line']) {
            $manager = collect($rows)->firstWhere('line', $row['manager_line'])['existing'];
            if ($manager) {
                $row['manager_id'] = $manager->id;
                $row['manager_line'] = null;
            }
        }

        $row['record'] = array_filter($row['record'], fn ($value, $key) => ! $this->same($existing->{$key}, $value), ARRAY_FILTER_USE_BOTH);
        $row['profile'] = array_filter($row['profile'], fn ($value, $key) => ! $this->same($existing->profile?->{$key}, $value), ARRAY_FILTER_USE_BOTH);
        if ($row['department'] && $existing->department_id !== null && ($departments[Str::lower($row['department'])] ?? null) === $existing->department_id) {
            $row['department'] = null;
        }
        if ($row['manager_id'] === $existing->manager_id) {
            $row['manager_id'] = null;
        }

        $changes = array_values(array_filter([
            ...array_keys($row['record']),
            $row['department'] ? 'department' : null,
            $row['manager_id'] || $row['manager_line'] ? 'manager' : null,
            ...array_keys($row['profile']),
            $row['contract'] ? 'contract_type' : null,
            ...($row['opening'] ? array_filter(self::OPENING, fn (string $key) => filled($row['values'][$key] ?? null)) : []),
        ]));

        return [...$row, 'outcome' => $changes === [] ? 'unchanged' : 'update', 'changes' => $changes];
    }

    /** A stored value and one from the file (dates as Y-m-d, enums by value). */
    private function same(mixed $stored, mixed $value): bool
    {
        $stored = match (true) {
            $stored instanceof BackedEnum => $stored->value,
            $stored instanceof DateTimeInterface => $stored->format('Y-m-d'),
            default => $stored,
        };

        return $stored !== null && (string) $stored === (string) $value;
    }

    /** @param array<string, mixed> $contract  Columns left empty in the file are not compared. */
    private function sameContract(EmploymentContract $known, array $contract): bool
    {
        return $known->type === $contract['type']
            && $known->start_date->toDateString() === $contract['start_date']
            && $known->end_date?->toDateString() === $contract['end_date']
            && ($contract['category'] === null || $known->category === $contract['category'])
            && ($contract['gross_salary'] === null || abs((float) $known->gross_salary - (float) $contract['gross_salary']) < 0.005);
    }

    /**
     * Saves the accepted rows, all together or not at all. The file is checked
     * again first: with more rejected rows than $accepted (what HR saw and
     * agreed to leave out), nothing is saved.
     *
     * @return array{created: list<int>, updated: int, unchanged: int, departments: int, check: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function import(string $path, User $actor, int $accepted = 0): array
    {
        $result = $this->check($path, $actor);

        if ($result['file_error'] || $result['errors'] > $accepted) {
            throw ValidationException::withMessages(['file' => $accepted > 0
                ? 'De nouvelles lignes sont rejetées depuis la simulation : rien n\'a été enregistré, vérifiez le résultat ci-dessous.'
                : 'Le fichier contient des erreurs : corrigez-les puis importez-le à nouveau.']);
        }
        if ($result['errors'] === $result['read']) {
            throw ValidationException::withMessages(['file' => 'Aucune ligne valide à importer.']);
        }

        $rows = array_filter($result['rows'], fn (array $row) => in_array($row['outcome'], ['create', 'update'], true));

        return DB::transaction(function () use ($result, $rows, $actor) {
            $departments = Department::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [Str::lower(trim($name)) => $id])->all();
            foreach ($result['new_departments'] as $name) {
                $departments[Str::lower($name)] = Department::create(['name' => $name])->id;
            }

            $created = [];
            $users = [];

            foreach ($rows as $row) {
                $user = $row['existing'] ?? new User;
                $record = $row['record'];

                if (! $user->exists) {
                    // No usable password until the invitation is used: random and never
                    // shown, so a cheap hash is safe (the normal one takes minutes for 500 rows).
                    $record += ['password' => Hash::make(Str::random(40), ['rounds' => 4]), 'role' => Role::User, 'email_verified_at' => now()];
                }
                if ($row['opening']) {
                    $record += ['opening_year' => $row['opening']['year'], 'opening_carried_days' => $row['opening']['carried'], 'opening_taken_days' => $row['opening']['taken']];
                }
                if ($row['department']) {
                    $record['department_id'] = $departments[Str::lower($row['department'])];
                }

                $user->forceFill($record)->save();
                $users[$row['line']] = $user;
                if ($row['action'] === 'create') {
                    $created[] = $user->id;
                }
            }

            // Managers once everyone exists (a manager can be a row of the same file).
            foreach ($rows as $row) {
                $managerId = $row['manager_line'] ? $users[$row['manager_line']]->id : $row['manager_id'];
                if ($managerId) {
                    $users[$row['line']]->forceFill(['manager_id' => $managerId])->save();
                }
            }

            foreach ($rows as $row) {
                $user = $users[$row['line']];

                if ($row['profile'] !== []) {
                    $profile = $user->profile ?? new EmployeeProfile(['user_id' => $user->id]);
                    $profile->user_id = $user->id;
                    $profile->fill($row['profile']);
                    $profile->updated_by = $actor->id;
                    $profile->save();
                    PersonalDataAccess::record($actor, $user, 'update_profile', 'Import Excel : '.implode(', ', array_map(fn ($key) => self::COLUMNS[$key][0], array_keys($row['profile']))));
                }

                if ($row['contract']) {
                    $user->contracts()->create([...$row['contract'], 'created_by' => $actor->id]);
                    PersonalDataAccess::record($actor, $user, 'update_contract', "Import Excel : {$row['contract']['type']->label()}");
                }
            }

            return [
                'created' => $created,
                'updated' => $result['updates'],
                'unchanged' => $result['unchanged'],
                'departments' => count($result['new_departments']),
                'check' => $result,
            ];
        });
    }

    /**
     * The rejected rows as an Excel file: « Employés », those rows in the
     * template's columns (the problem cells in red), to correct and import
     * as it is; « Rejets », one line per problem.
     *
     * @param  array<string, mixed>  $result  check()
     */
    public function rejects(array $result): string
    {
        $spreadsheet = new Spreadsheet;
        // First, because the import reads the first sheet.
        $employees = $spreadsheet->getActiveSheet();
        $this->employeesSheet($employees);
        $sheet = $spreadsheet->createSheet()->setTitle('Rejets');
        $sheet->fromArray([['Ligne', 'Nom', 'Colonne', 'Valeur', 'Motif']], null, 'A1');

        $columns = array_flip(array_keys(self::COLUMNS));
        $line = 2;
        $employeeLine = 2;
        foreach ($result['rows'] as $row) {
            if ($row['errors'] === []) {
                continue;
            }
            foreach ($columns as $key => $i) {
                if (filled($row['values'][$key] ?? null)) {
                    // As text: long numbers keep their digits, and nothing is run as a formula.
                    $employees->setCellValueExplicit([$i + 1, $employeeLine], $this->shown($key, $row['values']), DataType::TYPE_STRING);
                }
            }
            foreach ($row['errors'] as $problem) {
                $cells = [(string) $row['line'], $row['name'], self::COLUMNS[$problem['key']][0], $problem['value'], $problem['message']];
                foreach ($cells as $i => $cell) {
                    $sheet->setCellValueExplicit([$i + 1, $line], $cell, $i === 0 ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
                $employees->getStyle([$columns[$problem['key']] + 1, $employeeLine])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FECACA');
                $line++;
            }
            $employeeLine++;
        }

        $sheet->getStyle('A1:E1')->getFont()->setBold(true);
        $sheet->getStyle('E2:E'.max(2, $line - 1))->getAlignment()->setWrapText(true);
        foreach (['A' => 8, 'B' => 26, 'C' => 30, 'D' => 32, 'E' => 80] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->freezePane('A2');
        $spreadsheet->setActiveSheetIndex(1);

        $path = tempnam(sys_get_temp_dir(), 'rejets');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  array<string, mixed>  $values
     * @return Problem
     */
    private function problem(string $key, array $values, string $message): array
    {
        return ['key' => $key, 'value' => $this->shown($key, $values), 'message' => $message];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return Problem
     */
    private function rounded(string $key, array $values): array
    {
        return $this->problem($key, $values, self::COLUMNS[$key][0].' : saisissez-le en texte (Excel a arrondi le nombre).');
    }

    /**
     * A cell as HR would type it (dates read as Y-m-d back to JJ/MM/AAAA).
     *
     * @param  array<string, mixed>  $values
     */
    private function shown(string $key, array $values): string
    {
        $value = (string) ($values[$key] ?? '');

        return in_array($key, self::DATES, true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $d) ? "{$d[3]}/{$d[2]}/{$d[1]}" : $value;
    }

    /** @return list<array{line: int, values: array<string, mixed>}>|array{missing: list<string>} */
    private function read(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $byHeading = [];
        foreach (self::COLUMNS as $key => [$heading]) {
            $byHeading[$this->normalize($heading)] = $key;
            $byHeading[$this->normalize($key)] = $key;
        }

        $map = [];
        for ($c = 1; $c <= $highestColumn; $c++) {
            $heading = $this->normalize((string) $sheet->getCell([$c, 1])->getValue());
            if (isset($byHeading[$heading])) {
                $map[$c] = $byHeading[$heading];
            }
        }

        $missing = array_values(array_map(fn ($key) => self::COLUMNS[$key][0], array_diff(['name', 'email', 'hire_date'], $map)));
        if ($missing !== []) {
            return ['missing' => $missing];
        }

        $rows = [];
        for ($r = 2, $last = $sheet->getHighestDataRow(); $r <= $last; $r++) {
            $values = [];
            foreach ($map as $c => $key) {
                $cell = $sheet->getCell([$c, $r]);
                $value = $cell->getValue();
                if (in_array($key, self::DATES, true) && is_numeric($value)) {
                    $value = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
                } elseif (is_float($value) || is_int($value)) {
                    // A long identifier typed as a number lost its digits: flagged later.
                    $value = in_array($key, self::TEXT, true) && abs($value) >= 1e15 ? self::ROUNDED : (string) (is_float($value) && floor($value) == $value ? (int) $value : $value);
                }
                $values[$key] = is_string($value) ? trim($value) : $value;
            }

            if (collect($values)->filter(fn ($value) => filled($value))->isEmpty()) {
                continue; // empty row
            }
            $rows[] = ['line' => $r, 'values' => $values];
        }

        return $rows;
    }

    /** @return array{0: array<string, mixed>, 1: list<Problem>} The profile fields filled in, and their errors. */
    private function profile(array $v, ?User $existing): array
    {
        $errors = [];
        $data = [];
        foreach (self::PROFILE as $key) {
            $value = $v[$key] ?? null;
            if (blank($value)) {
                continue;
            }
            if ($value === self::ROUNDED) {
                $errors[] = $this->rounded($key, $v);

                continue;
            }

            $data[$key] = match ($key) {
                'gender' => match ($this->normalize($value)) {
                    'homme', 'h', 'm', 'masculin' => Gender::Male->value,
                    'femme', 'f', 'feminin' => Gender::Female->value,
                    default => $value,
                },
                'marital_status' => match (true) {
                    str_starts_with($this->normalize($value), 'celib') => MaritalStatus::Single->value,
                    str_starts_with($this->normalize($value), 'mari') => MaritalStatus::Married->value,
                    str_starts_with($this->normalize($value), 'divor') => MaritalStatus::Divorced->value,
                    str_starts_with($this->normalize($value), 'veu') => MaritalStatus::Widowed->value,
                    default => $value,
                },
                'birth_date' => $this->date($value) ?: $value,
                'cin' => strtoupper(preg_replace('/[\s.\-]/', '', (string) $value)),
                'cnss_number', 'rib' => preg_replace('/[\s.\-]/', '', (string) $value),
                default => is_string($value) ? $value : (string) $value,
            };
        }
        if ($data === []) {
            return [[], $errors];
        }

        $request = new UpdateEmployeeProfileRequest;
        $validator = Validator::make($data, array_intersect_key($request->rules(), $data), $request->messages(), $request->attributes());
        foreach ($validator->errors()->messages() as $key => $messages) {
            $errors[] = $this->problem($key, $v, self::COLUMNS[$key][0].' : '.$messages[0]);
            unset($data[$key]);
        }

        return [$data, $errors];
    }

    /** @return array{0: ?array<string, mixed>, 1: list<Problem>} The contract to create (if any column is filled), and its errors. */
    private function contract(array $v, ?string $hireDate): array
    {
        if (collect(self::CONTRACT)->every(fn ($key) => blank($v[$key] ?? null))) {
            return [null, []];
        }

        $errors = [];
        $type = match ($this->normalize((string) ($v['contract_type'] ?? ''))) {
            'cdi' => ContractType::Permanent,
            'cdd' => ContractType::FixedTerm,
            'anapec', 'contrat_anapec', 'contrat_anapec_insertion' => ContractType::Anapec,
            'stage' => ContractType::Internship,
            default => null,
        };
        if (! $type) {
            $errors[] = $this->problem('contract_type', $v, 'Type de contrat manquant ou inconnu (CDI, CDD, ANAPEC, Stage).');
        }

        $category = null;
        if (filled($v['contract_category'] ?? null)) {
            $category = match (true) {
                str_starts_with($this->normalize($v['contract_category']), 'cadre') => StaffCategory::Executive,
                str_starts_with($this->normalize($v['contract_category']), 'employ') => StaffCategory::Employee,
                str_starts_with($this->normalize($v['contract_category']), 'ouvrier') => StaffCategory::Worker,
                default => null,
            };
            if (! $category) {
                $errors[] = $this->problem('contract_category', $v, 'Catégorie inconnue (Cadre, Employé, Ouvrier).');
            }
        }

        $start = filled($v['contract_start'] ?? null) ? $this->date($v['contract_start']) : $hireDate;
        $end = filled($v['contract_end'] ?? null) ? $this->date($v['contract_end']) : null;
        if (! $start) {
            $errors[] = $this->problem('contract_start', $v, 'Début du contrat invalide.');
        }
        if ($end === false) {
            $errors[] = $this->problem('contract_end', $v, 'Fin du contrat invalide.');
        } elseif ($type?->requiresEndDate() && ! $end) {
            $errors[] = $this->problem('contract_end', $v, "Fin du contrat obligatoire pour un {$type->label()}.");
        } elseif ($start && $end && $end < $start) {
            $errors[] = $this->problem('contract_end', $v, 'La fin du contrat est avant son début.');
        }

        $salary = null;
        if (filled($v['gross_salary'] ?? null)) {
            $salary = str_replace([' ', ','], ['', '.'], (string) $v['gross_salary']);
            if (! is_numeric($salary) || $salary < 0) {
                $errors[] = $this->problem('gross_salary', $v, 'Salaire brut invalide.');
            }
        }

        if ($errors !== []) {
            return [null, $errors];
        }

        return [[
            'type' => $type,
            'category' => $category,
            'start_date' => $start,
            'end_date' => $end ?: null,
            'gross_salary' => $salary,
        ], []];
    }

    /**
     * The opening balance of an employee (if either column is filled), its errors and warnings.
     * It is given once, for the year of the switch: later years follow from the leave in the app.
     *
     * @return array{0: ?array{year: int, carried: float, taken: float}, 1: list<Problem>, 2: list<string>}
     */
    private function opening(array $v, ?User $existing, ?string $hireDate): array
    {
        if (collect(self::OPENING)->every(fn ($key) => blank($v[$key] ?? null))) {
            return [null, [], []];
        }

        $year = now()->year;
        $max = (float) LeaveRules::get('max_days_with_seniority');
        $errors = [];
        $days = [];
        foreach (self::OPENING as $key) {
            $value = $v[$key] ?? null;
            if (blank($value)) {
                // An empty cell keeps what this year's import already gave.
                $days[$key] = $existing?->opening_year === $year ? (float) $existing->{$key} : 0.0;

                continue;
            }
            $number = str_replace([' ', ','], ['', '.'], (string) $value);
            if (! is_numeric($number) || $number < 0 || fmod((float) $number * 2, 1.0) != 0.0) {
                $errors[] = $this->problem($key, $v, self::COLUMNS[$key][0].' : un nombre de jours positif, par demi-journée (ex. 7,5).');
            }
            $days[$key] = is_numeric($number) ? (float) $number : 0.0;
        }

        // The same file again, even a year later: already there, nothing to give twice.
        $filled = array_filter(self::OPENING, fn (string $key) => filled($v[$key] ?? null));
        if ($errors === [] && $existing?->opening_year && collect($filled)->every(fn (string $key) => (float) $existing->{$key} === $days[$key])) {
            return [null, [], []];
        }

        [$carried, $taken] = [$days['opening_carried_days'], $days['opening_taken_days']];
        if ($existing && ($existing->created_at?->year < $year || ($existing->opening_year && $existing->opening_year !== $year))) {
            $errors[] = $this->problem('opening_taken_days', $v, "Solde d'ouverture : {$existing->name} utilise l'application depuis une année précédente, son solde y est déjà calculé.");
        }
        if ($carried > $max) {
            $errors[] = $this->problem('opening_carried_days', $v, "Report année précédente : au plus {$this->days($max)} jours.");
        }
        if ($carried > 0 && $hireDate && $hireDate >= "{$year}-01-01") {
            $errors[] = $this->problem('opening_carried_days', $v, "Report année précédente : embauché(e) cette année, il n'y a rien à reporter.");
        }
        if ($taken > $max + $carried) {
            $errors[] = $this->problem('opening_taken_days', $v, 'Congés déjà pris : plus que les droits d\'une année et le report réunis.');
        }
        if ($errors !== []) {
            return [null, $errors, []];
        }

        $warnings = [];
        // Days earned by today, as the app counts them (from the hire date, with seniority).
        $earned = app(LeaveCalculator::class)->earnedDays(new User(['hire_date' => $hireDate]), $year, now());
        if ($taken > $earned + $carried) {
            $warnings[] = 'Solde d\'ouverture négatif : '.$this->days($taken - $earned - $carried).' jour(s) pris en avance sur les jours acquis.';
        }

        return [['year' => $year, 'carried' => $carried, 'taken' => $taken], [], $warnings];
    }

    private function days(float $days): string
    {
        return str_replace('.', ',', (string) ($days == floor($days) ? (int) $days : $days));
    }

    /** A date as Y-m-d; null when empty; false when unreadable. */
    private function date(mixed $value): string|false|null
    {
        if (blank($value)) {
            return null;
        }
        $value = trim((string) $value);

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue; // not this format
            }
            // Rejects overflows such as 31/02 (which would become 2 March).
            if ($date && $date->format($format) === $value && $date->year > 1900) {
                return $date->toDateString();
            }
        }

        return false;
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', Str::lower(Str::ascii(str_replace('*', '', $text)))), '_');
    }

    /** @return array<string, mixed> */
    private function fileError(string $message): array
    {
        return ['rows' => [], 'read' => 0, 'errors' => 0, 'creates' => 0, 'updates' => 0, 'unchanged' => 0, 'new_departments' => [], 'file_error' => $message];
    }
}
