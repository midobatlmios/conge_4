<?php

namespace App\Enums;

/** What the doctor's fitness form says: all HR may know, never the reason. */
enum FitnessResult: string
{
    case Fit = 'apte';
    case FitWithLimits = 'apte_reserves';
    case TemporarilyUnfit = 'inapte_temporaire';
    case Unfit = 'inapte';

    public function label(): string
    {
        return match ($this) {
            self::Fit => 'Apte',
            self::FitWithLimits => 'Apte avec aménagement',
            self::TemporarilyUnfit => 'Inapte temporairement',
            self::Unfit => 'Inapte au poste',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
