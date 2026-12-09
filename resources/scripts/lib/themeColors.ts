/**
 * Resolves a VAManager theme colour (see assets/css/theme-vars.css) to a concrete rgb() string.
 * Needed for canvas-based drawing (charts), which cannot read CSS variables.
 *
 *   themeColor('accent-400')        -> 'rgb(140 200 95)'
 *   themeColor('neutral-700', 0.5)  -> 'rgb(36 39 44 / 0.5)'
 */
export const themeColor = (name: string, alpha = 1): string => {
    const fallback = '128 128 128';
    let triplet = fallback;
    if (typeof window !== 'undefined' && typeof document !== 'undefined') {
        triplet = getComputedStyle(document.documentElement).getPropertyValue(`--vm-${name}`).trim() || fallback;
    }

    return alpha >= 1 ? `rgb(${triplet})` : `rgb(${triplet} / ${alpha})`;
};
