import React from 'react';
import styled, { css, keyframes } from 'styled-components/macro';

export type LightStatus = 'running' | 'starting' | 'stopping' | 'offline' | string | null | undefined;

type Tone = 'on' | 'busy' | 'off';

export const lightTone = (status: LightStatus): Tone =>
    status === 'running' ? 'on' : status === 'starting' || status === 'stopping' ? 'busy' : 'off';

const LABELS: Record<Tone, string> = { on: 'Running', busy: 'Starting', off: 'Offline' };

// Two-step blink so the light reads as "working" without smooth (non-pixel) fading.
const blink = keyframes`
    0%, 49% { opacity: 1; }
    50%, 100% { opacity: 0.35; }
`;

const Lamp = styled.svg<{ $tone: Tone }>`
    flex: none;
    image-rendering: pixelated;
    shape-rendering: crispEdges;
    color: ${({ $tone }) =>
        $tone === 'on'
            ? 'rgb(var(--vm-success))'
            : $tone === 'busy'
            ? 'rgb(var(--vm-warning))'
            : 'rgb(var(--vm-danger))'};

    ${({ $tone }) =>
        $tone === 'busy' &&
        css`
            & .lamp-face {
                animation: ${blink} 1s steps(1) infinite;
            }
        `};
`;

interface Props {
    status: LightStatus;
    /** Rendered size in px; keep to multiples of 6 so the pixels stay square. */
    size?: number;
    /** Override the accessible/tooltip label, e.g. "Stopping". */
    label?: string;
    className?: string;
}

/**
 * Pixel "status light": green running, amber starting/stopping, red offline.
 * A 6x6 pixel lamp with a dark rim and a highlight pixel; colour comes from the theme.
 */
const StatusLight = ({ status, size = 12, label, className }: Props) => {
    const tone = lightTone(status);
    const text = label ?? (status === 'stopping' ? 'Stopping' : LABELS[tone]);

    return (
        <Lamp
            $tone={tone}
            className={className}
            width={size}
            height={size}
            viewBox={'0 0 6 6'}
            role={'img'}
            aria-label={text}
        >
            <title>{text}</title>
            <path d={'M1 0h4v1h1v4h-1v1h-4v-1h-1v-4h1z'} fill={'rgb(var(--vm-edge))'} />
            <rect className={'lamp-face'} x={1} y={1} width={4} height={4} fill={'currentColor'} />
            <rect x={1} y={1} width={1} height={1} fill={'#ffffff'} opacity={0.75} />
            <rect x={4} y={4} width={1} height={1} fill={'#000000'} opacity={0.3} />
        </Lamp>
    );
};

export default StatusLight;
