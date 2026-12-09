/**
 * Chat-style colouring for console lines that arrive without their own ANSI colours.
 *
 * Recognises the common game-server log shapes:
 *   [12:34:56] [Server thread/WARN]: message        (Vanilla, Fabric, Forge, NeoForge)
 *   [12:34:56 WARN]: message                        (Paper, Purpur, Velocity)
 *   [2024-01-01 12:34:56:123 ERROR] message         (Bedrock Dedicated Server)
 *   WARN message / ERROR: message                   (bare level at the start)
 *
 * The timestamp is dimmed, the level tag is coloured, and WARN/ERROR message text takes the
 * level colour too, the way chat highlights system messages. Lines that already contain ANSI
 * escape codes are returned untouched so egg-provided colouring wins.
 */

const ESC = '\u001b[';
export const ANSI = {
    reset: `${ESC}0m`,
    dim: `${ESC}90m`,
    red: `${ESC}91m`,
    yellow: `${ESC}93m`,
    green: `${ESC}92m`,
    cyan: `${ESC}96m`,
    gray: `${ESC}37m`,
};

export type LogLevel = 'error' | 'warn' | 'info' | 'debug' | null;

const LEVEL_ALIASES: Record<string, Exclude<LogLevel, null>> = {
    FATAL: 'error',
    SEVERE: 'error',
    ERROR: 'error',
    ERR: 'error',
    WARN: 'warn',
    WARNING: 'warn',
    INFO: 'info',
    DEBUG: 'debug',
    TRACE: 'debug',
};

const LEVEL_COLOUR: Record<Exclude<LogLevel, null>, string> = {
    error: ANSI.red,
    warn: ANSI.yellow,
    info: ANSI.green,
    debug: ANSI.dim,
};

const LEVELS = Object.keys(LEVEL_ALIASES).join('|');

// [time] [thread/LEVEL]:   or   [time LEVEL]:   or   [date time LEVEL]
const BRACKETED = new RegExp(
    `^(\\[[^\\]]*?\\d{1,2}:\\d{2}(?::\\d{2})?(?:[.:,]\\d+)?)(\\s+(?:${LEVELS})\\]|\\]\\s*\\[[^\\]/]*/(?:${LEVELS})\\])(:?)(.*)$`
);
// LEVEL at the very start, followed by ':' or whitespace.
const BARE = new RegExp(`^(${LEVELS})(:|\\s)(.*)$`);

export const hasAnsi = (line: string): boolean => line.includes('\u001b[');

export const detectLevel = (line: string): LogLevel => {
    const bracketed = BRACKETED.exec(line);
    const token = bracketed ? /([A-Z]+)\]$/.exec(bracketed[2])?.[1] : BARE.exec(line)?.[1];
    return token ? LEVEL_ALIASES[token] ?? null : null;
};

export const colorizeLogLine = (line: string): string => {
    if (!line || hasAnsi(line)) return line;

    const level = detectLevel(line);
    if (!level) return line;

    const colour = LEVEL_COLOUR[level];
    const body = level === 'error' || level === 'warn' ? colour : level === 'debug' ? ANSI.dim : '';

    const bracketed = BRACKETED.exec(line);
    if (bracketed) {
        const [, time, tag, colon, rest] = bracketed;
        return `${ANSI.dim}${time}${ANSI.reset}${colour}${tag}${colon}${ANSI.reset}${body}${rest}${ANSI.reset}`;
    }

    const bare = BARE.exec(line)!;
    return `${colour}${bare[1]}${bare[2]}${ANSI.reset}${body}${bare[3]}${ANSI.reset}`;
};
