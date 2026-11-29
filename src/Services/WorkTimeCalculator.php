<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\AttendanceRecord;
use App\Entities\BreakSession;
use DateTimeImmutable;

/**
 * THE single place where attendance totals are calculated. Nothing stores totals;
 * everything shown (dashboard, histories, admin lists) comes from here.
 *
 * For one day, with END = left_at if finished, otherwise $now:
 *   break time       = Σ (break end, or END if still open) − break start, each clipped to [joined, END]
 *   worked time      = (END − joined) − break time, never below 0
 *   remaining time   = shift − worked time, never below 0       (0 = shift complete)
 *   expected finish  = joined + shift + break time            (an open break pushes it later, live)
 *   shift met        = whole worked minutes ≥ shift minutes   (green; otherwise red)
 *
 * $now is always passed in (never read here), so results are exact and testable.
 */
final class WorkTimeCalculator
{
    /**
     * @param list<BreakSession> $breaks All breaks of this record
     * @return array{
     *     workedSeconds: int, breakSeconds: int, remainingSeconds: int, workedMinutes: int, breakMinutes: int,
     *     expectedFinish: DateTimeImmutable, shiftMet: bool
     * }
     */
    public function summarize(AttendanceRecord $record, array $breaks, int $shiftMinutes, DateTimeImmutable $now): array
    {
        $joined = $record->getJoinedAt()->getTimestamp();
        $end    = $this->endOf($record, $now)->getTimestamp();

        $breakSeconds  = $this->breakSeconds($record, $breaks, $now);
        $workedSeconds = max(0, max(0, $end - $joined) - $breakSeconds);
        $workedMinutes = intdiv($workedSeconds, 60);

        return [
            'workedSeconds'    => $workedSeconds,
            'breakSeconds'     => $breakSeconds,
            'remainingSeconds' => max(0, $shiftMinutes * 60 - $workedSeconds),
            'workedMinutes'    => $workedMinutes,
            'breakMinutes'     => intdiv($breakSeconds, 60),
            'expectedFinish'   => $record->getJoinedAt()->setTimestamp($joined + $shiftMinutes * 60 + $breakSeconds),
            'shiftMet'         => $workedMinutes >= $shiftMinutes,
        ];
    }

    /**
     * Total break time in seconds. An open break counts up to END (now, or the leave time).
     * Each break is clipped to the working day, so bad data cannot inflate the total.
     *
     * @param list<BreakSession> $breaks
     */
    public function breakSeconds(AttendanceRecord $record, array $breaks, DateTimeImmutable $now): int
    {
        $dayStart = $record->getJoinedAt()->getTimestamp();
        $dayEnd   = $this->endOf($record, $now)->getTimestamp();
        $total    = 0;

        foreach ($breaks as $break) {
            $start = max($break->getStartedAt()->getTimestamp(), $dayStart);
            $end   = min(($break->getEndedAt() ?? $now)->getTimestamp(), $dayEnd);

            if ($end > $start) {
                $total += $end - $start;
            }
        }

        return $total;
    }

    /** The moment the day is measured up to: left_at when finished, otherwise now. */
    private function endOf(AttendanceRecord $record, DateTimeImmutable $now): DateTimeImmutable
    {
        return $record->getLeftAt() ?? $now;
    }
}