<?php

namespace App\Enums;

/** Disciplinary sanctions HR can record (art. 37 of the Labour Code). */
enum Sanction: string
{
    case Warning = 'avertissement';
    case Reprimand = 'blame';
    case Suspension = 'mise_a_pied';

    public function label(): string
    {
        return match ($this) {
            self::Warning => 'Avertissement',
            self::Reprimand => 'Blâme',
            self::Suspension => 'Mise à pied',
        };
    }

    /** Art. 37: the hearing of art. 62 is required from the 2nd reprimand, and for a suspension. */
    public function needsHearing(int $rank): bool
    {
        return $this === self::Suspension || ($this === self::Reprimand && $rank > 1);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
