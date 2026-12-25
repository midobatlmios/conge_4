<?php

namespace App\Enums;

/**
 * What a connected program's key may read (T7). The values are stored with the
 * key and answered by the API: they never change.
 */
enum ApiPermission: string
{
    case Employees = 'employees';
    case Leaves = 'leaves';
    case Absences = 'absences';
    case Balances = 'balances';
    /** Adds why someone is away (the kind of leave, sickness included) to leave requests and absences. */
    case Reasons = 'reasons';

    public function label(): string
    {
        return match ($this) {
            self::Employees => 'Employés',
            self::Leaves => 'Demandes de congé',
            self::Absences => 'Absences',
            self::Balances => 'Soldes de congés',
            self::Reasons => 'Motif des absences',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Employees => 'Nom, matricule, e-mail professionnel, poste, département, site, responsable, dates d’entrée et de sortie.',
            self::Leaves => 'Dates, nombre de jours et état de chaque demande.',
            self::Absences => 'Qui est absent, jour par jour.',
            self::Balances => 'Jours acquis, pris, reportés et restants.',
            self::Reasons => 'Ajoute le type de congé, dont la maladie, aux demandes et aux absences. À n’accorder que si le logiciel en a besoin.',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
