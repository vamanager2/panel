import tw from 'twin.macro';
import { createGlobalStyle } from 'styled-components/macro';
// Fonts are bundled (OFL-1.1), never loaded from a third-party CDN.
// @ts-expect-error untyped font file
import interFont from '@fontsource-variable/inter/files/inter-latin-wght-normal.woff2';
// @ts-expect-error untyped font file
import monoFont from '@fontsource-variable/jetbrains-mono/files/jetbrains-mono-latin-wght-normal.woff2';
// @ts-expect-error untyped font file
import pixelFont from '@fontsource/silkscreen/files/silkscreen-latin-400-normal.woff2';
// @ts-expect-error untyped font file
import pixelFontBold from '@fontsource/silkscreen/files/silkscreen-latin-700-normal.woff2';

const LATIN =
    'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD';

export default createGlobalStyle`
    @font-face {
        font-family: 'Inter Variable';
        font-style: normal;
        font-display: swap;
        font-weight: 100 900;
        src: url(${interFont}) format('woff2-variations');
        unicode-range: ${LATIN};
    }

    @font-face {
        font-family: 'JetBrains Mono Variable';
        font-style: normal;
        font-display: swap;
        font-weight: 100 800;
        src: url(${monoFont}) format('woff2-variations');
        unicode-range: ${LATIN};
    }

    @font-face {
        font-family: 'Silkscreen';
        font-style: normal;
        font-display: swap;
        font-weight: 400;
        src: url(${pixelFont}) format('woff2');
        unicode-range: ${LATIN};
    }

    @font-face {
        font-family: 'Silkscreen';
        font-style: normal;
        font-display: swap;
        font-weight: 700;
        src: url(${pixelFontBold}) format('woff2');
        unicode-range: ${LATIN};
    }

    body {
        ${tw`font-sans bg-neutral-800 text-neutral-200`};
        letter-spacing: 0.005em;
        -webkit-font-smoothing: antialiased;
    }

    /* Pixel font for headings. Silkscreen is a display face: no faux bold, tighter sizes. */
    h1, h2, h3, h4, h5, h6 {
        ${tw`font-header tracking-normal`};
        font-weight: 400;
        font-synthesis: none;
        line-height: 1.25;
    }

    p {
        ${tw`text-neutral-200 leading-snug font-sans`};
    }

    a {
        text-underline-offset: 2px;
    }

    code, kbd, pre, samp {
        ${tw`font-mono`};
    }

    img.pixelated, .pixelated img, svg.pixelated {
        image-rendering: pixelated;
    }

    form {
        ${tw`m-0`};
    }

    textarea, select, input, button {
        ${tw`outline-none`};
    }

    /* Visible, square keyboard focus everywhere (WCAG 2.4.7). */
    :focus-visible {
        outline: 2px solid rgb(var(--vm-accent-400));
        outline-offset: 2px;
    }

    ::selection {
        background: rgb(var(--vm-accent-600));
        color: rgb(var(--vm-accent-50));
    }

    input[type=number]::-webkit-outer-spin-button,
    input[type=number]::-webkit-inner-spin-button {
        -webkit-appearance: none !important;
        margin: 0;
    }

    input[type=number] {
        -moz-appearance: textfield !important;
    }

    /* Blocky scroll bars */
    * {
        scrollbar-color: rgb(var(--vm-neutral-bg-500)) rgb(var(--vm-neutral-900));
    }

    ::-webkit-scrollbar {
        background: rgb(var(--vm-neutral-900));
        width: 14px;
        height: 14px;
    }

    ::-webkit-scrollbar-thumb {
        background: rgb(var(--vm-neutral-bg-500));
        border: 2px solid rgb(var(--vm-neutral-900));
        box-shadow: inset 2px 2px 0 0 var(--vm-bevel-hi), inset -2px -2px 0 0 var(--vm-bevel-lo);
    }

    ::-webkit-scrollbar-corner {
        background: transparent;
    }

    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after {
            transition-duration: 0.01ms !important;
            animation-duration: 0.01ms !important;
        }
    }
`;
