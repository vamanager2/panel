import { css } from 'styled-components/macro';

/**
 * Shared "menu block" styling for VAManager 2.0: hard 2px edge, inset bevel (light top-left,
 * dark bottom-right), square corners, and a pressed state that drops 2px.
 * Colours come from the theme variables in theme-vars.css, so both light and dark modes work.
 */
export const bevel = 'inset 2px 2px 0 0 var(--vm-bevel-hi), inset -2px -2px 0 0 var(--vm-bevel-lo)';
export const bevelPressed = 'inset 2px 2px 0 0 var(--vm-bevel-lo)';

export const blockButton = css`
    position: relative;
    border: 2px solid rgb(var(--vm-edge));
    border-radius: 0;
    box-shadow: ${bevel};
    font-family: Silkscreen, 'Inter Variable', system-ui, sans-serif;
    font-weight: 400;
    letter-spacing: 0.02em;
    line-height: 1.2;
    transition: background-color 80ms linear, color 80ms linear;

    &:active:not(:disabled) {
        transform: translateY(2px);
        box-shadow: ${bevelPressed};
    }

    &:disabled {
        cursor: not-allowed;
        opacity: 0.6;
    }
`;

/** Flat stone surface with a 2px edge: cards, boxes and panels. */
export const stonePanel = css`
    background-color: rgb(var(--vm-neutral-700));
    border: 2px solid rgb(var(--vm-edge));
    border-radius: 0;
    box-shadow: ${bevel};
`;

/** Recessed well: inputs, console, code. */
export const sunkenWell = css`
    background-color: rgb(var(--vm-neutral-900));
    border: 2px solid rgb(var(--vm-edge));
    border-radius: 0;
    box-shadow: inset 2px 2px 0 0 var(--vm-bevel-lo);
`;
