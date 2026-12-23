<?php

namespace App\Enums;

/** What the company hands out (roadmap 7.6). */
enum EquipmentKind: string
{
    case Computer = 'ordinateur';
    case Phone = 'telephone';
    case Badge = 'badge';
    case Vehicle = 'vehicule';
    case Keys = 'cles';
    case Other = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Computer => 'Ordinateur',
            self::Phone => 'Téléphone',
            self::Badge => 'Badge',
            self::Vehicle => 'Véhicule',
            self::Keys => 'Clés',
            self::Other => 'Autre',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case) => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
