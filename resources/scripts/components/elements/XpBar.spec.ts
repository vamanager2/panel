import { litSegments, xpLevel } from '@/components/elements/XpBar';

describe('XpBar', () => {
    it('picks the colour level from the fill fraction', () => {
        expect(xpLevel(0)).toBe('ok');
        expect(xpLevel(0.74)).toBe('ok');
        expect(xpLevel(0.75)).toBe('warn');
        expect(xpLevel(0.89)).toBe('warn');
        expect(xpLevel(0.9)).toBe('alarm');
        expect(xpLevel(1.5)).toBe('alarm');
    });

    it('lights whole segments, at least one for any usage, never more than the bar holds', () => {
        expect(litSegments(0, 20)).toBe(0);
        expect(litSegments(0.001, 20)).toBe(1);
        expect(litSegments(0.5, 20)).toBe(10);
        expect(litSegments(1, 20)).toBe(20);
        expect(litSegments(2, 20)).toBe(20);
        expect(litSegments(NaN, 20)).toBe(0);
        expect(litSegments(-1, 20)).toBe(0);
    });
});
