<?php

namespace App\Enums;

/** At work, or on the way there or back (treated the same by the law). */
enum AccidentKind: string
{
    case Work = 'travail';
    case Commute = 'trajet';

    public function label(): string
    {
        return match ($this) {
            self::Work => 'Accident du travail',
            self::Commute => 'Accident de trajet',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
