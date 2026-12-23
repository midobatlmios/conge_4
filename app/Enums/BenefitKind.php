<?php

namespace App\Enums;

/** What a benefit plan (7.8) covers. */
enum BenefitKind: string
{
    case Retirement = 'retraite';
    case Health = 'sante';

    public function label(): string
    {
        return match ($this) {
            self::Retirement => 'Retraite complémentaire (CIMR…)',
            self::Health => 'Assurance maladie complémentaire (mutuelle)',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
