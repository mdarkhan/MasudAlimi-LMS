// How loud a live class sounds, drawn as a moving row of bars (owner 2026-12-29). Pure parts tested by `npm test`.

/**
 * 0…1 for an RMS of 0…1. The ear hears in decibels, so the scale does too: a quiet room stays near the bottom, ordinary speech
 * moves around the middle, and only a voice close to distortion reaches the top.
 */
export function loudness(rms) {
    if (!(rms > 0)) return 0;
    const db = 20 * Math.log10(rms);
    return Math.min(1, Math.max(0, (db + 50) / 46)) ** 1.3;
}

/** Up at once, down slowly, so the bars follow the words without flickering. */
export const follow = (was, now) => (now > was ? was + (now - was) * 0.7 : was + (now - was) * 0.35);

/** Newest sound on the right; the older ones move left. `el` holds the bars. */
export function wave(el) {
    const bars = [...el.children];
    const seen = bars.map(() => 0);
    let level = 0;
    return (now) => {
        level = follow(level, now);
        seen.shift();
        seen.push(level);
        bars.forEach((bar, i) => { bar.style.transform = `scaleY(${Math.max(0.08, seen[i]).toFixed(3)})`; });
        return level;
    };
}
