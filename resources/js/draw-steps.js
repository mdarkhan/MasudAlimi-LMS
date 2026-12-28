// A long list drawn a few rows at a time (the Quran reader's long surahs): how many rows the next step may take.
/** From the last step's size and time (ms), a size that keeps one step near `budget` ms, growing at most twofold, 1 to 40 rows. */
export function nextStep(size, took, budget = 12) {
    return Math.max(1, Math.min(size * 2, 40, Math.floor((size * budget) / Math.max(took, 0.5))));
}
