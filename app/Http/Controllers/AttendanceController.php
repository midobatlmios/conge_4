<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use App\Notifications\AppNotice;
use App\Services\AttendanceCalculator;
use App\Services\TimeClock;
use App\Services\WorkPlanning;
use App\Support\ShiftTimes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The employee's own attendance: clock in and out with a button (time taken
 * from the server), see their month, and ask for a correction of a past day.
 */
class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $month = $this->month($request);
        $to = $month->copy()->endOfMonth()->startOfDay()->min(today());
        $days = $month->gt(today()) ? [] : ($this->calculator->days(collect([$user]), $month, $to)[$user->id] ?? []);

        return Inertia::render('Attendance', [
            'month' => $month->format('Y-m'),
            'today' => self::todayState($user, $this->calculator),
            'days' => array_reverse($days),
            'totals' => $this->calculator->totals($days),
            'schedule' => self::scheduleProps($this->calculator),
            'corrections' => $user->attendanceCorrections()->with('decider:id,name')->latest()->limit(20)->get()->map->present(),
        ]);
    }

    public function clockIn(Request $request, TimeClock $clock): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->calculator->isTracking(), 403, "Le pointage n'est pas encore activé.");

        $now = $clock->now($user);
        if ($now['action'] !== 'in') {
            return back()->with('error', $now['opens_at'] === null
                ? "Votre arrivée est déjà pointée aujourd'hui."
                : __('Votre journée commence à :start : vous pourrez pointer à partir de :time.', [
                    'start' => ShiftTimes::time($now['planned']->shift->start), 'time' => $now['opens_at'],
                ]));
        }

        AttendanceRecord::create(['user_id' => $user->id, 'date' => $now['date']->toDateString(), 'clock_in' => now()->format('H:i')]);

        return back()->with('success', __('Arrivée pointée à :time.', ['time' => now()->format('H:i')]));
    }

    public function clockOut(Request $request, TimeClock $clock): RedirectResponse
    {
        $now = $clock->now($request->user());
        $record = $now['record'];

        if ($now['action'] !== 'out') {
            return back()->with('error', $record ? "Votre départ est déjà pointé aujourd'hui." : "Pointez d'abord votre arrivée.");
        }

        // Never before the arrival: that would read as the next day.
        $sinceMidnight = (int) $now['date']->diffInMinutes(now());
        $arrival = AttendanceCalculator::arrival($record->clock_in, $now['planned']->shift);
        $record->update(['clock_out' => $sinceMidnight < $arrival ? $record->clock_in : now()->format('H:i')]);

        return back()->with('success', now()->hour >= 5 && now()->hour < 16
            ? __('Départ pointé à :time. Bonne journée !', ['time' => $record->clock_out])
            : __('Départ pointé à :time. Bonne soirée !', ['time' => $record->clock_out]));
    }

    /** Ask to fix a past day (or today's arrival): forgotten clocking, wrong time. */
    public function requestCorrection(Request $request, WorkPlanning $planning): RedirectResponse
    {
        $user = $request->user();
        $since = $this->calculator->schedule()['since'];
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', ...($since ? ['after_or_equal:'.$since->toDateString()] : [])],
            'clock_in' => ['required', 'date_format:H:i'],
            'clock_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'date.after_or_equal' => 'Le pointage a commencé le '.$since?->format('d/m/Y').'.',
        ], ['date' => 'jour', 'clock_in' => 'arrivée', 'clock_out' => 'départ', 'reason' => 'motif']);

        // After the arrival, or the next morning for a shift that ends then.
        $in = $validated['clock_in'];
        $out = $validated['clock_out'] ?? null;
        if ($out !== null && $out <= $in && ! AttendanceCalculator::endsNextDay($in, $out, $planning->dayOf($user, Carbon::parse($validated['date']))->shift)) {
            return back()->withErrors(['clock_out' => "Le départ doit suivre l'arrivée."]);
        }

        if ($user->attendanceCorrections()->pending()->whereDate('date', $validated['date'])->exists()) {
            return back()->withErrors(['date' => 'Une correction de ce jour attend déjà une décision.']);
        }

        $user->attendanceCorrections()->create($validated);

        // Whoever decides: the manager (or today's delegate), else HR.
        $manager = $user->approvingManager();
        $deciders = $manager ? collect([$manager->approvalRecipient($user)]) : AppNotice::hr($user);
        Notification::send($deciders, new AppNotice(':name demande une correction de pointage pour le :date.', [
            'name' => $user->name, 'date' => Carbon::parse($validated['date'])->format('d/m/Y'),
        ], '/pointage/corrections'));

        return back()->with('success', 'Correction envoyée : votre responsable ou le service RH va la valider.');
    }

    /**
     * What the clock button shows now.
     *
     * @return array<string, mixed>
     */
    public static function todayState(User $user, AttendanceCalculator $calculator): array
    {
        $now = app(TimeClock::class)->now($user);
        $planned = $now['planned'];

        return [
            'tracking' => $calculator->isTracking(),
            'working_day' => $planned->shift !== null,
            // The hours planned, when they are not the company's usual ones.
            'shift' => $planned->usual ? null : $planned->shift?->present(),
            'clock_in' => $now['record']?->clock_in,
            'clock_out' => $now['record']?->clock_out,
            'action' => $now['action'],
            // Too early to clock in: from this time.
            'opens_at' => $now['opens_at'],
        ];
    }

    /** @return array<string, mixed> */
    public static function scheduleProps(AttendanceCalculator $calculator): array
    {
        $s = $calculator->schedule();

        return [
            'start' => ShiftTimes::time($s['start']),
            'lunch_start' => ShiftTimes::time($s['lunch_start']),
            'lunch_end' => ShiftTimes::time($s['lunch_end']),
            'end' => ShiftTimes::time($s['end']),
            'tolerance' => $s['tolerance'],
            'since' => $s['since']?->toDateString(),
            'expected' => $s['expected'],
        ];
    }

    /** The requested month (YYYY-MM), this month by default. */
    private function month(Request $request): Carbon
    {
        $value = (string) $request->query('month');

        return preg_match('/^\d{4}-\d{2}$/', $value)
            ? Carbon::createFromFormat('Y-m-d', "{$value}-01")->startOfDay()
            : today()->startOfMonth();
    }
}
