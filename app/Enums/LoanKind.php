<?php

namespace App\Enums;

/** Money the company lent or paid early (7.9). */
enum LoanKind: string
{
    /** Repaid by monthly deductions of a tenth of the salary at most (Code du travail, art. 386). */
    case Loan = 'pret';

    /** Salary already earned, paid early: not a loan (art. 386, 3rd paragraph), deducted in one go. */
    case Advance = 'avance';

    public function label(): string
    {
        return match ($this) {
            self::Loan => 'Prêt',
            self::Advance => 'Avance sur salaire',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
