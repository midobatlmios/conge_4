<?php

namespace App\Enums;

/** How the hearing of art. 62 went. */
enum HearingOutcome: string
{
    case Held = 'tenu';
    case Absent = 'absent';
    case Refused = 'refus';

    public function label(): string
    {
        return match ($this) {
            self::Held => 'Entretien tenu',
            self::Absent => 'Employé absent',
            self::Refused => 'Refus de poursuivre la procédure',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
