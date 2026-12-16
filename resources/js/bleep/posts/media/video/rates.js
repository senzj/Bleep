// Duration-based playback speed ceilings. Short clips cap lower so a tiny
// video does not blur past, while longer videos allow faster fast-forward.
export const MAX_HOLD_RATE = 4;

export function maxRateForDuration(duration) {
    if (!Number.isFinite(duration) || duration <= 0) {
        return MAX_HOLD_RATE;
    }

    if (duration < 600) {
        return 2;
    }

    if (duration < 1800) {
        return 3;
    }

    if (duration < 3600) {
        return 3.5;
    }

    return 4;
}
