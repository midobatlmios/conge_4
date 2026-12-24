<?php

namespace App\Services\Analytics;

use App\Models\Candidate;
use App\Models\JobOffer;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Recruitment funnel per offer (roadmap 10.6).
 *
 * - Current: candidates in each of the 6 stages now: the board's columns.
 * - Reached: candidates who got at least that far. Reaching a stage counts
 *   the ones before it (an interview can be scheduled straight from a new
 *   application). A rejected candidate reached the stage they were rejected
 *   from (from the stage history; unknown before 10.6: the application only).
 * - Conversion of a step = reached the next stage ÷ reached the previous one.
 * - Time of a step: median days between entering the two stages, over the
 *   candidates for whom both are recorded (a skipped stage has no date).
 */
class RecruitmentFunnel
{
    /** The way forward; « rejected » leaves it. */
    public const PATH = ['new', 'screening', 'interview', 'offer', 'hired'];

    /** @return array<string, mixed> */
    public function compute(): array
    {
        $offers = JobOffer::query()
            ->where('status', '!=', 'draft')
            ->with(['department:id,name', 'candidates.stageChanges'])
            ->orderByDesc('published_at')->orderByDesc('id')
            ->get()
            ->filter(fn (JobOffer $offer) => $offer->candidates->isNotEmpty());

        return [
            'stages' => array_keys(Candidate::STAGES),
            'path' => self::PATH,
            'offers' => $offers->map(fn (JobOffer $offer) => [
                'id' => $offer->id,
                'title' => $offer->title,
                'department' => $offer->department?->name,
                'status' => $offer->status,
                ...$this->funnel($offer->candidates),
            ])->values()->all(),
            'total' => $this->funnel($offers->flatMap->candidates),
        ];
    }

    /** @return array{candidates: int, current: array<string, int>, reached: array<string, int>, steps: list<array<string, mixed>>} */
    public function funnel(Collection $candidates): array
    {
        $current = array_fill_keys(array_keys(Candidate::STAGES), 0);
        foreach ($candidates as $candidate) {
            $current[$candidate->stage]++;
        }

        $journeys = $candidates->map(fn (Candidate $candidate) => $this->journey($candidate));
        $reached = [];
        foreach (self::PATH as $index => $stage) {
            $reached[$stage] = $journeys->filter(fn (array $journey) => $journey['furthest'] >= $index)->count();
        }

        $steps = [];
        for ($i = 1; $i < count(self::PATH); $i++) {
            [$from, $to] = [self::PATH[$i - 1], self::PATH[$i]];
            $days = $journeys
                ->filter(fn (array $journey) => isset($journey['entered'][$from], $journey['entered'][$to]))
                ->map(fn (array $journey) => max(0, $journey['entered'][$from]->diffInMinutes($journey['entered'][$to])) / 1440)
                ->values();
            $steps[] = [
                'from' => $from,
                'to' => $to,
                'conversion' => $reached[$from] > 0 ? (int) round($reached[$to] / $reached[$from] * 100) : null,
                'median_days' => $days->isEmpty() ? null : round(Stats::quantile($days, 0.5), 1),
                'timed' => $days->count(),
            ];
        }

        return ['candidates' => $candidates->count(), 'current' => $current, 'reached' => $reached, 'steps' => $steps];
    }

    /** @return array{furthest: int, entered: array<string, CarbonInterface|null>} How far a candidate got, and when they entered each recorded stage. */
    private function journey(Candidate $candidate): array
    {
        $entered = ['new' => $candidate->created_at];
        $furthest = 0;

        foreach ($candidate->stageChanges as $change) {
            $index = array_search($change->to_stage, self::PATH, true);
            if ($index === false) {
                // Rejected: they had got as far as the stage they left.
                $from = array_search($change->from_stage, self::PATH, true);
                $furthest = max($furthest, $from === false ? 0 : $from);

                continue;
            }
            $entered[$change->to_stage] ??= $change->changed_at;
            $furthest = max($furthest, $index);
        }

        $now = array_search($candidate->stage, self::PATH, true);

        return ['furthest' => max($furthest, $now === false ? 0 : $now), 'entered' => $entered];
    }
}
