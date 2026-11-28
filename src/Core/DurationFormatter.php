<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * The ONE place that turns a duration into text. Every shift, worked, break and
 * remaining time on every page goes through here, so the wording is identical everywhere.
 *
 *   480 → "8 hours"    450 → "7 hours 30 min"    60 → "1 hour"    45 → "45 min"    0 → "0 min"
 *
 * Pure functions: no state, no configuration, so the methods are static.
 */
final class DurationFormatter
{
    public static function format(int $minutes): string
    {
        if ($minutes < 0) {
            throw new InvalidArgumentException("A duration cannot be negative ({$minutes} minutes).");
        }

        ['hours' => $hours, 'minutes' => $rest] = self::split($minutes);

        $parts = [];

        if ($hours > 0) {
            $parts[] = $hours . ($hours === 1 ? ' hour' : ' hours');
        }

        if ($rest > 0 || $hours === 0) {
            $parts[] = $rest . ' min';
        }

        return implode(' ', $parts);
    }

    /**
     * Rounds DOWN to whole minutes (59 seconds → "0 min").
     */
    public static function fromSeconds(int $seconds): string
    {
        if ($seconds < 0) {
            throw new InvalidArgumentException("A duration cannot be negative ({$seconds} seconds).");
        }

        return self::format(intdiv($seconds, 60));
    }

    /**
     * 450 → ['hours' => 7, 'minutes' => 30]. Used to fill the Hours/Minutes fields of the shift input.
     *
     * @return array{hours: int, minutes: int}
     */
    public static function split(int $minutes): array
    {
        if ($minutes < 0) {
            throw new InvalidArgumentException("A duration cannot be negative ({$minutes} minutes).");
        }

        return ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60];
    }
}