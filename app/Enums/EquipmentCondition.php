<?php

namespace App\Enums;

/** State of an item when handed out or returned. */
enum EquipmentCondition: string
{
    case New = 'neuf';
    case Good = 'bon';
    case Worn = 'use';
    case Damaged = 'endommage';
    /** At the return only: never came back. The item leaves the stock. */
    case Lost = 'perdu';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Neuf',
            self::Good => 'Bon état',
            self::Worn => 'Usé',
            self::Damaged => 'Endommagé',
            self::Lost => 'Perdu ou non rendu',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
