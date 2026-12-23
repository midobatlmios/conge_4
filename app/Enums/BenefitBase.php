<?php

namespace App\Enums;

/** What the shares of a benefit plan (7.8) apply to. */
enum BenefitBase: string
{
    case Gross = 'brut';              // CIMR Al Kamil, most mutuelles
    case AboveCeiling = 'au_dessus';  // CIMR Al Mounassib
    case Fixed = 'forfait';

    public function label(): string
    {
        return match ($this) {
            self::Gross => '% du salaire brut',
            self::AboveCeiling => '% de la part du brut au-dessus du plafond CNSS',
            self::Fixed => 'Montant fixe par mois (DH)',
        };
    }

    /** The part of a gross salary the percentage applies to; null for a fixed amount. */
    public function of(float $gross, float $cnssCeiling): ?float
    {
        return match ($this) {
            self::Gross => $gross,
            self::AboveCeiling => round(max(0, $gross - $cnssCeiling), 2),
            self::Fixed => null,
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $base) => ['value' => $base->value, 'label' => $base->label()], self::cases());
    }
}
