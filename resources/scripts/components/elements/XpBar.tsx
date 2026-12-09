import React from 'react';
import styled from 'styled-components/macro';

type Level = 'ok' | 'warn' | 'alarm';

export const xpLevel = (fraction: number): Level => (fraction >= 0.9 ? 'alarm' : fraction >= 0.75 ? 'warn' : 'ok');

/** Number of lit segments for a fraction; any non-zero usage lights at least one block. */
export const litSegments = (fraction: number, segments: number): number => {
    if (!Number.isFinite(fraction) || fraction <= 0) return 0;
    return Math.min(segments, Math.max(1, Math.round(fraction * segments)));
};

const COLOURS: Record<Level, string> = {
    ok: 'var(--vm-success)',
    warn: 'var(--vm-warning)',
    alarm: 'var(--vm-danger)',
};

const Track = styled.div<{ $segments: number }>`
    display: grid;
    grid-template-columns: repeat(${({ $segments }) => $segments}, minmax(0, 1fr));
    gap: 2px;
    padding: 2px;
    height: 14px;
    background-color: rgb(var(--vm-neutral-900));
    border: 2px solid rgb(var(--vm-edge));
    box-shadow: inset 2px 2px 0 0 var(--vm-bevel-lo);
`;

const Segment = styled.span<{ $lit: boolean; $level: Level; $unknown: boolean }>`
    display: block;
    background-color: ${({ $lit, $level }) => ($lit ? `rgb(${COLOURS[$level]})` : 'rgb(var(--vm-neutral-700))')};
    box-shadow: ${({ $lit }) => ($lit ? 'inset 0 2px 0 0 rgb(255 255 255 / 0.35)' : 'none')};
    opacity: ${({ $unknown }) => ($unknown ? 0.5 : 1)};
`;

interface Props {
    /** Current value in any unit. */
    value: number;
    /** Maximum in the same unit. 0 or less means "no limit": the bar stays unlit and only the text is shown. */
    max: number;
    /** Short label, e.g. "CPU". Used for the accessible name. */
    label: string;
    /** Text shown under the bar, e.g. "1.2 GiB / 4 GiB". */
    valueText?: string;
    segments?: number;
    className?: string;
}

/**
 * Resource bar in the style of an XP bar: segmented pixel blocks, green, then amber at 75%, red at 90%.
 */
const XpBar = ({ value, max, label, valueText, segments = 20, className }: Props) => {
    const limited = max > 0;
    const fraction = limited ? value / max : 0;
    const lit = limited ? litSegments(fraction, segments) : 0;
    const level = xpLevel(fraction);

    return (
        <div className={className}>
            <div
                role={'meter'}
                aria-label={label}
                aria-valuemin={0}
                aria-valuemax={limited ? max : undefined}
                aria-valuenow={value}
                aria-valuetext={valueText}
            >
                <Track $segments={segments} aria-hidden>
                    {Array.from({ length: segments }, (_, i) => (
                        <Segment key={i} $lit={i < lit} $level={level} $unknown={!limited} />
                    ))}
                </Track>
            </div>
            {valueText && (
                <p className={'mt-1 text-xs font-mono text-neutral-400 whitespace-nowrap'}>
                    <span className={'font-pixel text-neutral-300 mr-1'}>{label}</span>
                    {valueText}
                </p>
            )}
        </div>
    );
};

export default XpBar;
