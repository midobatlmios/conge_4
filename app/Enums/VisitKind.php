<?php

namespace App\Enums;

/** Why an employee sees the occupational doctor (art. 327 of the Labour Code). */
enum VisitKind: string
{
    case Hiring = 'embauche';
    case Periodic = 'periodique';
    case Return = 'reprise';
    case Requested = 'demande';

    public function label(): string
    {
        return match ($this) {
            self::Hiring => "Visite d'embauche",
            self::Periodic => 'Visite périodique',
            self::Return => 'Visite de reprise',
            self::Requested => 'Visite à la demande',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
