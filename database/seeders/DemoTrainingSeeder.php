<?php

namespace Database\Seeders;

use App\Models\EmployeeSkill;
use App\Models\Review;
use App\Models\Skill;
use App\Models\Training;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Demo training (7.2): this year's plan with a session done (refund being
 * asked for), one coming up and one training still without a session, plus the
 * skills matrix. Runs after DemoReviewSeeder: its « Excel avancé » needs are
 * partly covered by the plan. Does nothing when a plan already exists.
 */
class DemoTrainingSeeder extends Seeder
{
    private const SKILLS = ['Excel', 'Anglais professionnel', 'Conduite de chariot élévateur', 'Premiers secours'];

    public function run(): void
    {
        app(CurrentCompany::class)->set(DemoSeeder::$companyId);
        if (Training::exists()) {
            return;
        }

        mt_srand(2028);
        $hr = User::where('email', 'rh@'.DemoSeeder::$domain)->first();
        $people = User::active()->where('email', 'like', '%@'.DemoSeeder::$domain)->orderBy('id')->get();
        $skills = collect(self::SKILLS)->mapWithKeys(fn (string $name) => [$name => Skill::create(['name' => $name])]);
        foreach ($people as $person) {
            foreach ($skills as $skill) {
                if (mt_rand(0, 2) > 0) {
                    EmployeeSkill::create(['user_id' => $person->id, 'skill_id' => $skill->id, 'level' => mt_rand(1, 4), 'assessed_on' => today()->subDays(mt_rand(30, 300)), 'assessed_by' => $hr?->id]);
                }
            }
        }

        // Forklifts are driven in the warehouse: the job sets this level, not the draw.
        $forklift = $skills['Conduite de chariot élévateur'];
        EmployeeSkill::where('skill_id', $forklift->id)->delete();
        foreach (['Cariste' => 4, "Chef d'équipe entrepôt" => 4, 'Magasinier' => 3, 'Préparateur de commandes' => 2] as $job => $level) {
            foreach ($people->where('job_title', $job) as $person) {
                EmployeeSkill::create(['user_id' => $person->id, 'skill_id' => $forklift->id, 'level' => $level, 'assessed_on' => today()->subDays(90), 'assessed_by' => $hr?->id]);
            }
        }

        $year = now()->year;
        $plan = fn (string $title, string $skill, float $budget, ?string $provider, string $objective) => Training::create([
            'year' => $year, 'title' => $title, 'skill_id' => $skills[$skill]->id, 'budget' => $budget,
            'provider' => $provider, 'objective' => $objective, 'created_by' => $hr?->id,
        ]);

        $excel = $plan('Excel avancé', 'Excel', 18000, 'Atlas Formation', 'Tableaux croisés, formules de recherche et suivi des ventes.');
        $needs = Review::whereNotNull('training_needs')->whereHas('campaign', fn ($query) => $query->where('year', $year))->limit(3)->get();
        $needs->each(fn (Review $review) => $review->update(['training_id' => $excel->id]));
        // A finished session always lies in the plan's year, even in early January.
        $done = today()->subDays(40)->max(now()->startOfYear());
        $this->session($excel, $done->toDateString(), 14, 12000, $people->take(6), done: true);

        $safety = $plan('Sauveteur secouriste du travail', 'Premiers secours', 9000, 'Croissant Secours', 'Deux secouristes par site.');
        $this->session($safety, today()->addDays(20)->toDateString(), 12, 8500, $people->slice(6, 5));

        $plan('Anglais commercial', 'Anglais professionnel', 25000, null, 'Accueillir et relancer les clients étrangers.');
    }

    /** @param  Collection<int, User>  $people */
    private function session(Training $training, string $day, float $hours, float $cost, Collection $people, bool $done = false): void
    {
        $session = $training->sessions()->create([
            'starts_on' => $day, 'ends_on' => $day, 'hours' => $hours, 'location' => 'Siège, salle de réunion', 'cost' => $cost,
            'status' => $done ? 'done' : 'planned',
            ...($done ? ['refund_status' => 'filed', 'refund_expected' => round($cost * 0.7, 2), 'refund_filed_on' => today()->toDateString(), 'refund_reference' => 'CSF-DEMO-01'] : []),
        ]);
        foreach ($people->values() as $i => $person) {
            $absent = $done && $i === 5;
            $session->participants()->create([
                'user_id' => $person->id,
                'status' => $done ? ($absent ? 'absent' : 'present') : 'registered',
                'hours' => $done ? ($absent ? 0 : $hours) : null,
                'level_after' => $done && ! $absent ? 3 : null,
            ]);
        }
    }
}
