'use strict';

/**
 * Live attendance counter for the employee dashboard.
 *
 * The server renders exact figures at page load into #attendance-live data-* attributes.
 * This script only adds the seconds elapsed SINCE PAGE LOAD (the browser's clock is never
 * trusted for the time of day). Nothing is sent back: a reload recalculates from the database.
 *
 *   working   worked time + worked clock grow;  time left shrinks;  break and expected finish stay
 *   on_break  break time + break clock grow;    worked and time left stay;  expected finish moves later
 *
 * formatMinutes() MUST match App\Core\DurationFormatter::format() (PHP), and the "time left" rules
 * (minutes rounded UP, "Shift complete" at 0) MUST match views/employee/dashboard.php. Change both together.
 */
document.addEventListener('DOMContentLoaded', () => {
    const root = document.getElementById('attendance-live');

    if (!root) {
        return;
    }

    const state = root.dataset.state;

    if (state !== 'working' && state !== 'on_break') {
        return; // finished or not started: nothing moves
    }

    const loadedAt     = Date.now();
    const workedAtLoad = Number(root.dataset.workedSeconds);
    const breakAtLoad  = Number(root.dataset.breakSeconds);
    const shiftMinutes = Number(root.dataset.shiftMinutes);
    const expectedLoad = Number(root.dataset.expectedFinish); // unix seconds

    const timeFormat = new Intl.DateTimeFormat('en-US', {
        timeZone: root.dataset.timezone,
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });

    const part        = (name) => root.querySelector(`[data-live="${name}"]`);
    const worked      = part('worked');
    const workedClock = part('worked-clock');
    const left        = part('left');
    const leftClock   = part('left-clock');
    const breakTime   = part('break');
    const breakClock  = part('break-clock');
    const expected    = part('expected');

    const tick = () => {
        const elapsed          = Math.max(0, Math.floor((Date.now() - loadedAt) / 1000));
        const workedSeconds    = state === 'working' ? workedAtLoad + elapsed : workedAtLoad;
        const breakSeconds     = state === 'on_break' ? breakAtLoad + elapsed : breakAtLoad;
        const expectedAt       = state === 'on_break' ? expectedLoad + elapsed : expectedLoad;
        const workedMinutes    = Math.floor(workedSeconds / 60);
        const remainingSeconds = Math.max(0, shiftMinutes * 60 - workedSeconds);

        setText(worked, formatMinutes(workedMinutes));
        setText(workedClock, formatClock(workedSeconds));
        setText(left, remainingSeconds === 0 ? 'Shift complete' : formatMinutes(Math.ceil(remainingSeconds / 60)));
        setText(leftClock, formatClock(remainingSeconds));
        setText(breakTime, formatMinutes(Math.floor(breakSeconds / 60)));
        setText(breakClock, formatClock(breakSeconds));
        setText(expected, timeFormat.format(new Date(expectedAt * 1000)));

        // Same whole-minute rule as WorkTimeCalculator::shiftMet.
        const met = workedMinutes >= shiftMinutes;
        worked?.classList.toggle('worktime-met', met);
        worked?.classList.toggle('worktime-short', !met);
        left?.classList.toggle('worktime-met', remainingSeconds === 0);
    };

    tick();
    setInterval(tick, 1000);
});

/** 480 → "8 hours", 450 → "7 hours 30 min", 60 → "1 hour", 45 → "45 min", 0 → "0 min" */
function formatMinutes(minutes) {
    const hours = Math.floor(minutes / 60);
    const rest  = minutes % 60;
    const parts = [];

    if (hours > 0) {
        parts.push(hours + (hours === 1 ? ' hour' : ' hours'));
    }

    if (rest > 0 || hours === 0) {
        parts.push(rest + ' min');
    }

    return parts.join(' ');
}

/** 19800 → "05:30:00" */
function formatClock(seconds) {
    const hours   = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const secs    = seconds % 60;

    return [hours, minutes, secs].map((n) => String(n).padStart(2, '0')).join(':');
}

/** Touch the DOM only when the text actually changes. */
function setText(node, text) {
    if (node && node.textContent.trim() !== text) {
        node.textContent = text;
    }
}