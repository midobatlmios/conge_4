<?php

namespace App\Enums;

/** The 4-level scale of the skills matrix (7.2). */
enum SkillLevel: int
{
    case Beginner = 1;
    case Practising = 2;
    case Autonomous = 3;
    case Expert = 4;

    public function label(): string
    {
        return match ($this) {
            self::Beginner => 'Débutant',
            self::Practising => 'Pratique',
            self::Autonomous => 'Autonome',
            self::Expert => 'Expert',
        };
    }

    /** @return list<array{value: int, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $level) => ['value' => $level->value, 'label' => $level->label()], self::cases());
    }
}
