<?php

namespace App\Enums;

/**
 * Why an employee leaves (roadmap 7.1b). It decides whether a notice is
 * suggested and whether the legal dismissal indemnity (art. 53) applies.
 */
enum DepartureReason: string
{
    case Resignation = 'demission';
    case Dismissal = 'licenciement';
    case SeriousMisconduct = 'faute_grave';
    case FixedTermEnd = 'fin_cdd';
    case TrialEnd = 'fin_essai';
    case MutualAgreement = 'accord';
    case Retirement = 'retraite';
    case Death = 'deces';

    public function label(): string
    {
        return match ($this) {
            self::Resignation => 'Démission',
            self::Dismissal => 'Licenciement',
            self::SeriousMisconduct => 'Licenciement pour faute grave',
            self::FixedTermEnd => 'Fin de CDD',
            self::TrialEnd => "Fin de période d'essai",
            self::MutualAgreement => "Départ d'un commun accord",
            self::Retirement => 'Départ à la retraite',
            self::Death => 'Décès',
        };
    }

    /** A notice period applies (resignation or dismissal, except serious misconduct). */
    public function hasNotice(): bool
    {
        return $this === self::Resignation || $this === self::Dismissal;
    }

    /** The legal dismissal indemnity applies (art. 52: not for serious misconduct). */
    public function hasSeverance(): bool
    {
        return $this === self::Dismissal;
    }

    /** @return list<array{value: string, label: string, notice: bool}> */
    public static function options(): array
    {
        return array_map(fn (self $reason) => ['value' => $reason->value, 'label' => $reason->label(), 'notice' => $reason->hasNotice()], self::cases());
    }
}
