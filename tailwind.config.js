const colors = require('tailwindcss/colors');

// VAManager 2.0 theme. Colour values live in CSS variables generated from brand/palette.py
// (resources/scripts/assets/css/theme-vars.css), so light/dark switching is a single attribute
// on <html> and every existing `neutral-*` / `primary-*` class follows along.
// Function form works with both Tailwind 3 (CSS build) and the Tailwind 2 bundled in twin.macro.
const v =
    (name) =>
    ({ opacityVariable, opacityValue } = {}) => {
        if (opacityValue !== undefined) return `rgb(var(--vm-${name}) / ${opacityValue})`;
        if (opacityVariable !== undefined) return `rgb(var(--vm-${name}) / var(${opacityVariable}, 1))`;
        return `rgb(var(--vm-${name}))`;
    };
const steps = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900];
const scale = (name) => Object.fromEntries(steps.map((s) => [s, v(`${name}-${s}`)]));

const neutral = scale('neutral');
// Background/border utilities get darker mid-tones for 400/500 so light text on them stays readable,
// while `text-neutral-500` keeps a lighter value that passes contrast on cards.
const neutralSurface = { ...neutral, 400: v('neutral-bg-400'), 500: v('neutral-bg-500') };
const accent = scale('accent');

// Blocky look: hard bevels instead of soft shadows.
const bevel = 'inset 2px 2px 0 0 var(--vm-bevel-hi), inset -2px -2px 0 0 var(--vm-bevel-lo)';

module.exports = {
    content: ['./resources/scripts/**/*.{js,ts,tsx}'],
    theme: {
        borderRadius: {
            none: '0',
            sm: '0',
            DEFAULT: '0',
            md: '0',
            lg: '0',
            xl: '0',
            '2xl': '0',
            '3xl': '0',
            full: '9999px',
        },
        boxShadow: {
            sm: bevel,
            DEFAULT: bevel,
            md: bevel,
            lg: bevel,
            xl: bevel,
            '2xl': bevel,
            inner: 'inset 2px 2px 0 0 var(--vm-bevel-lo)',
            bevel,
            none: 'none',
        },
        extend: {
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', 'system-ui', 'sans-serif'],
                header: ['Silkscreen', '"Inter Variable"', 'system-ui', 'sans-serif'],
                pixel: ['Silkscreen', 'monospace'],
                mono: ['"JetBrains Mono Variable"', '"JetBrains Mono"', 'ui-monospace', 'monospace'],
            },
            colors: {
                black: '#121316',
                // "primary" and "blue" both map to the VAManager green accent.
                primary: accent,
                blue: accent,
                accent,
                gray: neutral,
                neutral,
                cyan: colors.cyan,
                edge: v('edge'),
                danger: v('danger'),
                warning: v('warning'),
                success: v('success'),
            },
            backgroundColor: {
                gray: neutralSurface,
                neutral: neutralSurface,
            },
            borderColor: {
                gray: neutralSurface,
                neutral: neutralSurface,
                DEFAULT: v('edge'),
            },
            borderWidth: {
                DEFAULT: '2px',
                1: '1px',
            },
            fontSize: {
                '2xs': '0.625rem',
            },
            transitionDuration: {
                250: '250ms',
            },
        },
    },
    plugins: [
        require('@tailwindcss/line-clamp'),
        require('@tailwindcss/forms')({
            strategy: 'class',
        }),
    ],
};
