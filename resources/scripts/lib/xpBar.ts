export type XpLevel = 'ok' | 'warn' | 'alarm';

/** Colour level of a resource bar: green, amber from 75%, red from 90%. */
export const xpLevel = (fraction: number): XpLevel => (fraction >= 0.9 ? 'alarm' : fraction >= 0.75 ? 'warn' : 'ok');

/** Number of lit segments for a fraction; any non-zero usage lights at least one block. */
export const litSegments = (fraction: number, segments: number): number => {
    if (!Number.isFinite(fraction) || fraction <= 0) return 0;
    return Math.min(segments, Math.max(1, Math.round(fraction * segments)));
};
