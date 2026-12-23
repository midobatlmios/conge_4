<?php

namespace Database\Seeders;

use App\Enums\AccidentKind;
use App\Enums\EquipmentCondition;
use App\Enums\EquipmentKind;
use App\Enums\FitnessResult;
use App\Enums\Sanction;
use App\Enums\VisitKind;
use App\Models\DisciplinaryCase;
use App\Models\EquipmentHandover;
use App\Models\EquipmentItem;
use App\Models\MedicalVisit;
use App\Models\User;
use App\Models\WorkAccident;
use App\Services\OccupationalHealth;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Demo HR administration (7.5 to 7.7): equipment in use, in stock and not
 * returned by someone who left; medical visits done, booked and late; one
 * accident with a declaration still to make; a warning given and a suspension
 * waiting for its hearing. Does nothing when equipment already exists.
 */
class DemoHrAdministrationSeeder extends Seeder
{
    /** @var Collection<string, User> By name. */
    private Collection $people;

    private ?User $hr;

    public function run(OccupationalHealth $health): void
    {
        app(CurrentCompany::class)->set(DemoSeeder::$companyId);
        if (EquipmentItem::exists()) {
            return;
        }

        mt_srand(2029);
        $this->hr = User::where('email', 'rh@'.DemoSeeder::$domain)->first();
        $this->people = User::where('email', 'like', '%@'.DemoSeeder::$domain)->orderBy('id')->get()->keyBy('name');

        $this->equipment();
        $this->visits($health);
        $this->accident();
        $this->discipline();
    }

    private function equipment(): void
    {
        $laptops = ['Sara Bennani', 'Mehdi Lahlou', 'Adil Mansouri', 'Nora Benali', 'Zineb Harti', 'Imane Chraibi'];
        foreach ($laptops as $i => $name) {
            $this->handOver($name, [
                $this->item(EquipmentKind::Computer, 'Dell Latitude 5440', sprintf('DL-5440-%03d', $i + 1), 9800),
                $this->item(EquipmentKind::Badge, 'Badge d\'accès', sprintf('B-%03d', $i + 1), null),
            ]);
        }
        $this->handOver('Said Amrani', [
            $this->item(EquipmentKind::Vehicle, 'Renault Master', '12345-A-6', 285000),
            $this->item(EquipmentKind::Phone, 'Samsung Galaxy A35', 'IMEI 356000000000017', 3400),
        ]);
        $this->handOver('Rachid Boukhris', [$this->item(EquipmentKind::Keys, 'Clés de l\'entrepôt', 'Jeu 1', null)]);
        // Left last spring without giving it back.
        $this->handOver('Hamza El Ouardi', [$this->item(EquipmentKind::Badge, 'Badge d\'accès', 'B-019', null)]);

        $this->item(EquipmentKind::Computer, 'HP ProBook 450', 'HP-450-001', 7900);
        $this->item(EquipmentKind::Phone, 'Samsung Galaxy A35', 'IMEI 356000000000025', 3400);
        $this->item(EquipmentKind::Computer, 'Lenovo ThinkPad T480', 'LN-480-004', 6200)
            ->update(['retired_on' => now()->subMonths(3)->toDateString(), 'retired_reason' => 'En panne']);
    }

    private function item(EquipmentKind $kind, string $name, string $reference, ?int $value): EquipmentItem
    {
        return EquipmentItem::create([
            'kind' => $kind, 'name' => $name, 'reference' => $reference, 'value' => $value,
            'purchased_on' => now()->subMonths(mt_rand(10, 30))->toDateString(),
        ]);
    }

    /** @param list<EquipmentItem> $items */
    private function handOver(string $name, array $items): void
    {
        $person = $this->people[$name];
        $handover = EquipmentHandover::create([
            'user_id' => $person->id,
            'handed_on' => now()->subMonths(9)->max(Carbon::parse($person->hire_date))->toDateString(),
            'handed_by' => $this->hr?->id,
        ]);
        foreach ($items as $item) {
            $handover->assignments()->create(['equipment_item_id' => $item->id, 'condition_out' => EquipmentCondition::Good]);
        }
    }

    private function visits(OccupationalHealth $health): void
    {
        foreach ($this->people as $name => $person) {
            // Leila has just arrived: her hiring visit is still to be planned.
            if ($person->deactivated_at || $name === 'Leila Ouazzani') {
                continue;
            }

            $hired = Carbon::parse($person->hire_date);
            $done = match ($name) {
                'Said Amrani' => today()->subMonths(13),
                'Brahim Ouhssain' => today()->subMonths(12)->addDays(15),
                default => today()->subDays(mt_rand(40, 300)),
            };
            $isHiring = $done->lt($hired->copy()->addMonth());
            $done = $isHiring ? $hired->copy()->addDays(10) : $done;
            $restricted = $name === 'Mustapha Ait Taleb';

            MedicalVisit::create([
                'user_id' => $person->id,
                'kind' => $isHiring ? VisitKind::Hiring : VisitKind::Periodic,
                'done_on' => $done->toDateString(),
                'doctor' => 'Dr Bensouda',
                'result' => $restricted ? FitnessResult::FitWithLimits : FitnessResult::Fit,
                'restrictions' => $restricted ? 'Pas de port de charges de plus de 15 kg.' : null,
                'next_due_on' => $health->nextAfter($person, $done)->toDateString(),
                'created_by' => $this->hr?->id,
            ]);
        }

        MedicalVisit::create([
            'user_id' => $this->people['Brahim Ouhssain']->id, 'kind' => VisitKind::Periodic,
            'planned_on' => today()->addDays(10)->toDateString(), 'doctor' => 'Dr Bensouda', 'created_by' => $this->hr?->id,
        ]);
    }

    /** Declared to the insurer; the regional labour office still has to be told. */
    private function accident(): void
    {
        $day = today()->subDays(4);
        WorkAccident::create([
            'user_id' => $this->people['Abdelali Ziani']->id,
            'kind' => AccidentKind::Work,
            'occurred_at' => $day->copy()->setTime(10, 30),
            'place' => 'Entrepôt, quai 2',
            'circumstances' => 'Glissade sur un sol mouillé en déchargeant une palette.',
            'injuries' => 'Douleur au poignet droit',
            'witnesses' => 'Rachid Boukhris',
            'reported_on' => $day->toDateString(),
            'insurer' => 'Assurance Atlas',
            'claim_number' => 'AT-'.$day->year.'-0042',
            'insurer_declared_on' => today()->subDays(2)->toDateString(),
            'created_by' => $this->hr?->id,
        ]);
    }

    private function discipline(): void
    {
        $facts = today()->subMonths(4);
        $this->openCase('Reda Fassi', Sanction::Warning, $facts, 'Trois retards de plus de 30 minutes en une semaine, sans justification.')->update([
            'decided_on' => $facts->copy()->addDays(5)->toDateString(),
            'grounds' => 'Ces retards répétés ont désorganisé l\'accueil des clients malgré un premier rappel oral.',
            'notified_on' => $facts->copy()->addDays(6)->toDateString(),
            'notified_by' => 'main',
        ]);

        $this->openCase('Anas Belkadi', Sanction::Suspension, today()->subDays(2), 'Refus d\'effectuer une tournée prévue au planning, devant deux clients.')->update([
            'convoked_on' => today()->subDay()->toDateString(),
            'hearing_at' => today()->addDays(3)->setTime(10, 0),
            'hearing_place' => 'Bureau des ressources humaines',
        ]);
    }

    private function openCase(string $name, Sanction $sanction, Carbon $day, string $facts): DisciplinaryCase
    {
        $case = new DisciplinaryCase([
            'user_id' => $this->people[$name]->id, 'sanction' => $sanction, 'facts_on' => $day->toDateString(),
            'noticed_on' => $day->toDateString(), 'facts' => $facts, 'created_by' => $this->hr?->id,
        ]);
        $case->refreshRank();
        $case->save();

        return $case;
    }
}
