<?php

namespace App\Enums;

/**
 * Who does a checklist task: the HR team, the employee's manager, the
 * employee, or a named person (the IT person, the office manager…). There is
 * no IT role: HR names that person on the task.
 */
enum ChecklistOwner: string
{
    case Hr = 'rh';
    case Manager = 'manager';
    case Employee = 'employee';
    case Person = 'person';

    public function label(): string
    {
        return match ($this) {
            self::Hr => 'RH',
            self::Manager => 'Responsable',
            self::Employee => 'Employé',
            self::Person => 'Personne désignée',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $owner) => ['value' => $owner->value, 'label' => $owner->label()], self::cases());
    }
}
