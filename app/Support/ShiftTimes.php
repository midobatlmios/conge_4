<?php

namespace App\Support;

/**
 * The hours of a shift, in minutes from the midnight its day starts at: a
 * night from 22:00 to 06:00 runs from 1320 to 1800. A shift belongs to the
 * day it starts on.
 */
final readonly class ShiftTimes
{
    /** Minutes in a day. */
    public const DAY = 1440;

    private function __construct(
        public string $name,
        public ?string $color,
        public int $start,
        public int $end,
        public int $breakStart,
        public int $breakEnd,
    ) {}

    /** @param array<string, mixed> $shift  name, color and HH:MM times: starts_at, ends_at, break_start, break_end */
    public static function from(array $shift): self
    {
        $start = self::minutes($shift['starts_at']);
        $end = self::minutes($shift['ends_at']);
        $end += $end <= $start ? self::DAY : 0;

        if (blank($shift['break_start'] ?? null) || blank($shift['break_end'] ?? null)) {
            // No break: an empty one in the middle, where a half day of leave is cut.
            $breakStart = $breakEnd = intdiv($start + $end, 2);
        } else {
            $breakStart = self::minutes($shift['break_start']);
            $breakStart += $breakStart < $start ? self::DAY : 0;
            $breakEnd = self::minutes($shift['break_end']);
            while ($breakEnd < $breakStart) {
                $breakEnd += self::DAY;
            }
        }

        return new self($shift['name'], $shift['color'] ?? null, $start, $end, $breakStart, $breakEnd);
    }

    /** "08:30" → 510. */
    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    /** 1800 → "06:00". */
    public static function time(int $minutes): string
    {
        $minutes = ($minutes % self::DAY + self::DAY) % self::DAY;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** Minutes at work between two times, the break left out. */
    public function between(int $from, int $to): int
    {
        return max(0, $to - $from - max(0, min($to, $this->breakEnd) - max($from, $this->breakStart)));
    }

    /** Minutes at work over the whole shift. */
    public function length(): int
    {
        return $this->between($this->start, $this->end);
    }

    public function crossesMidnight(): bool
    {
        return $this->end > self::DAY;
    }

    /** The same shift as another, whatever its color. */
    public function sameHours(?self $other): bool
    {
        return $other !== null && [$this->name, $this->start, $this->end, $this->breakStart, $this->breakEnd]
            === [$other->name, $other->start, $other->end, $other->breakStart, $other->breakEnd];
    }

    /** "22:00–06:00" */
    public function hours(): string
    {
        return self::time($this->start).'–'.self::time($this->end);
    }

    /** @return array{name: string, color: string|null, hours: string, minutes: int} For the pages. */
    public function present(): array
    {
        return ['name' => $this->name, 'color' => $this->color, 'hours' => $this->hours(), 'minutes' => $this->length()];
    }
}
