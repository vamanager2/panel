import { ANSI, colorizeLogLine, detectLevel } from '@/lib/consoleColors';

// eslint-disable-next-line no-control-regex
const strip = (s: string) => s.replace(/\u001b\[[0-9;]*m/g, '');

describe('@/lib/consoleColors', () => {
    describe('detectLevel', () => {
        it.each([
            ['[12:34:56] [Server thread/INFO]: Done (3.2s)!', 'info'],
            ["[12:34:56] [Server thread/WARN]: Can't keep up!", 'warn'],
            ['[12:34:56] [main/ERROR]: Failed to start', 'error'],
            ['[12:34:56 INFO]: Starting minecraft server', 'info'],
            ['[12:34:56 WARN]: Plugin is outdated', 'warn'],
            ['[12:34:56 ERROR]: Could not load plugin', 'error'],
            ['[2024-01-01 12:34:56:123 ERROR] Network port occupied', 'error'],
            ['[2024-01-01 12:34:56:123 INFO] Server started.', 'info'],
            ['[12:34:56] [Worker/DEBUG]: tick', 'debug'],
            ['SEVERE: legacy plugin crash', 'error'],
            ['WARNING: something', 'warn'],
            ['ERROR something broke', 'error'],
        ])('%s -> %s', (line, level) => {
            expect(detectLevel(line)).toBe(level);
        });

        it.each([
            'Loading libraries, please wait...',
            '<Steve> I said WARN: not a log line',
            'Information about INFO',
            '',
        ])('returns null for %p', (line) => {
            expect(detectLevel(line)).toBeNull();
        });
    });

    describe('colorizeLogLine', () => {
        it('keeps the visible text identical', () => {
            const lines = [
                "[12:34:56] [Server thread/WARN]: Can't keep up!",
                '[12:34:56 ERROR]: Could not load plugin',
                'SEVERE: crash',
            ];
            lines.forEach((line) => expect(strip(colorizeLogLine(line))).toBe(line));
        });

        it('colours warnings yellow and errors red', () => {
            expect(colorizeLogLine('[12:34:56 WARN]: careful')).toContain(ANSI.yellow);
            expect(colorizeLogLine('[12:34:56 ERROR]: broken')).toContain(ANSI.red);
        });

        it('dims the timestamp', () => {
            expect(colorizeLogLine('[12:34:56 INFO]: hi').startsWith(`${ANSI.dim}[12:34:56`)).toBe(true);
        });

        it('does not touch lines that already have ANSI colours', () => {
            const line = '\u001b[33m[12:34:56 WARN]: coloured by the egg\u001b[0m';
            expect(colorizeLogLine(line)).toBe(line);
        });

        it('does not touch plain lines', () => {
            expect(colorizeLogLine('Loading libraries')).toBe('Loading libraries');
        });
    });
});
