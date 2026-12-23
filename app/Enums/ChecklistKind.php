<?php

namespace App\Enums;

use App\Models\ChecklistTask;

/**
 * Arrival or departure checklist. Due dates count from the hire date
 * (arrival) or the last day (departure). defaults() is the template a company
 * starts with; HR changes it on « Arrivées et départs ».
 */
enum ChecklistKind: string
{
    case Arrival = 'arrivee';
    case Departure = 'depart';

    public function label(): string
    {
        return match ($this) {
            self::Arrival => 'Arrivée',
            self::Departure => 'Départ',
        };
    }

    /** What the due dates count from. */
    public function referenceLabel(): string
    {
        return match ($this) {
            self::Arrival => "date d'embauche",
            self::Departure => 'dernier jour',
        };
    }

    /**
     * The template a company starts with: [title, owner, days from the reference
     * date, what it is tied to (ChecklistTask::EQUIPMENT: waits for the equipment)].
     *
     * @return list<array{0: string, 1: ChecklistOwner, 2: int, 3?: string}>
     */
    public function defaults(): array
    {
        return match ($this) {
            self::Arrival => [
                ['Préparer et faire signer le contrat de travail', ChecklistOwner::Hr, -7],
                ['Informatique : préparer le poste, la messagerie et les accès', ChecklistOwner::Hr, -3],
                ["Déclarer l'employé à la CNSS", ChecklistOwner::Hr, 0],
                ['Collecter la copie de la CIN, le RIB et les diplômes', ChecklistOwner::Hr, 0],
                ["Accueillir l'employé et présenter l'équipe", ChecklistOwner::Manager, 0],
                ['Lire le règlement intérieur et la notice de protection des données', ChecklistOwner::Employee, 3],
                ['Fixer les objectifs de la période d\'essai', ChecklistOwner::Manager, 7],
                ['Faire le point après un mois', ChecklistOwner::Manager, 30],
            ],
            self::Departure => [
                ['Entretien de départ', ChecklistOwner::Manager, -5],
                ['Organiser la passation des dossiers', ChecklistOwner::Manager, -3],
                ["Informatique : récupérer l'ordinateur et fermer les accès", ChecklistOwner::Hr, 0],
                ['Récupérer le badge, les clés et le matériel', ChecklistOwner::Hr, 0, ChecklistTask::EQUIPMENT],
                ['Faire signer le reçu pour solde de tout compte', ChecklistOwner::Hr, 0],
                ['Remettre le certificat de travail', ChecklistOwner::Hr, 0],
                ['Déclarer la sortie à la CNSS (déclaration du mois)', ChecklistOwner::Hr, 10],
            ],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
