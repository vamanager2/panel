#!/usr/bin/env python3
"""
VAManager 2.0 palette: single source of truth for the theme colour tokens.

    python3 brand/palette.py           check WCAG contrast of the pairs the UI uses
    python3 brand/palette.py --write   check, then write resources/scripts/assets/css/theme-vars.css

The neutral and accent scales are exposed to Tailwind as CSS variables
(see tailwind.config.js). The light theme mirrors the dark scale, so a class such as
`bg-neutral-700 text-neutral-200` is a light-on-dark card in dark mode and a
dark-on-light card in light mode, with no component changes.
"""
import sys

# Brief: bg #1b1d21, surface #24272c, edge #121316, text #e8e6e1, muted #9a9890, accent #6fb546
DARK = {
    "neutral": {
        50: "#f5f4f0", 100: "#e8e6e1", 200: "#d7d5cf", 300: "#bfbdb6", 400: "#9a9890",
        500: "#93918a", 600: "#373a41", 700: "#24272c", 800: "#1b1d21", 900: "#121316",
    },
    "accent": {
        50: "#121316", 100: "#e3f2d8", 200: "#c6e5ae", 300: "#a6d585", 400: "#8cc85f",
        500: "#7dbf52", 600: "#6fb546", 700: "#5d9b3a", 800: "#3a6622", 900: "#23401a",
    },
    # bg-/border- utilities use these for steps 400/500 (raised mid-tones); text- utilities use "neutral".
    "neutral-bg": {400: "#5a5e66", 500: "#4a4e56"},
    "edge": "#121316", "bevel-hi": "rgb(255 255 255 / 0.10)", "bevel-lo": "rgb(0 0 0 / 0.45)",
    "danger": "#d9533f", "danger-fg": "#121316", "warning": "#e0a526", "success": "#6fb546",
}

# Brief: bg #e9e4d8, surface #f6f2e8, edge #b9ae96, text #2b2a27, accent #4a7f2c
LIGHT = {
    "neutral": {
        50: "#1a1917", 100: "#2b2a27", 200: "#33322e", 300: "#3e3c37", 400: "#55524a",
        500: "#5e5b53", 600: "#ddd6c6", 700: "#f6f2e8", 800: "#e9e4d8", 900: "#d2c9b4",
    },
    "accent": {
        50: "#ffffff", 100: "#23401a", 200: "#2c5120", 300: "#355f25", 400: "#3d6b23",
        500: "#447629", 600: "#4a7f2c", 700: "#3d6b23", 800: "#c9dfb6", 900: "#e3f0d8",
    },
    "neutral-bg": {400: "#b9ae96", 500: "#cbc2ad"},
    "edge": "#b9ae96", "bevel-hi": "rgb(255 255 255 / 0.70)", "bevel-lo": "rgb(80 66 40 / 0.22)",
    "danger": "#a3321f", "danger-fg": "#ffffff", "warning": "#8a5a00", "success": "#3d6b23",
}

# (foreground, background, minimum ratio, note). 4.5 = AA body text, 3.0 = AA large text / UI parts.
PAIRS = [
    ("neutral.100", "neutral.800", 4.5, "body text on page"),
    ("neutral.200", "neutral.700", 4.5, "text on card"),
    ("neutral.300", "neutral.700", 4.5, "secondary text on card"),
    ("neutral.300", "neutral.800", 4.5, "secondary text on page"),
    ("neutral.400", "neutral.700", 4.5, "muted text on card"),
    ("neutral.400", "neutral.800", 4.5, "muted text on page"),
    ("neutral.500", "neutral.700", 4.5, "small print on card"),
    ("neutral.500", "neutral.800", 4.5, "small print on page"),
    ("neutral.200", "neutral.900", 4.5, "text in inputs/console"),
    ("neutral.400", "neutral.900", 4.5, "placeholder in inputs"),
    ("neutral.200", "neutral.600", 4.5, "text on hover row"),
    ("neutral.100", "neutral.600", 4.5, "text on raised control"),
    ("neutral.50", "neutral-bg.500", 4.5, "text on raised chip"),
    ("neutral.100", "neutral-bg.500", 4.5, "text on raised chip"),
    ("accent.50", "accent.600", 4.5, "primary button label"),
    ("accent.400", "neutral.700", 4.5, "link on card"),
    ("accent.400", "neutral.800", 4.5, "link on page"),
    ("danger-fg", "danger", 4.5, "danger button label"),
    ("warning", "neutral.700", 3.0, "warning text/icon on card"),
    ("success", "neutral.700", 3.0, "status light on card"),
    ("danger", "neutral.700", 3.0, "offline light on card"),
    ("edge", "neutral.700", 1.0, "card border (decorative)"),
]


def get(theme: dict, key: str) -> str:
    if "." in key:
        scale, step = key.split(".")
        return theme[scale][int(step)]
    return theme[key]


def lum(hex_color: str) -> float:
    rgb = [int(hex_color[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    lin = [c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in rgb]
    return 0.2126 * lin[0] + 0.7152 * lin[1] + 0.0722 * lin[2]


def ratio(a: str, b: str) -> float:
    la, lb = sorted((lum(a), lum(b)), reverse=True)
    return (la + 0.05) / (lb + 0.05)


def hex_to_rgb_triplet(h: str) -> str:
    return " ".join(str(int(h[i:i + 2], 16)) for i in (1, 3, 5))


def css_vars(theme: dict) -> str:
    out = []
    for scale in ("neutral", "accent", "neutral-bg"):
        for step, value in theme[scale].items():
            out.append(f"--vm-{scale}-{step}: {hex_to_rgb_triplet(value)};")
    for key in ("edge", "danger", "danger-fg", "warning", "success"):
        out.append(f"--vm-{key}: {hex_to_rgb_triplet(theme[key])};")
    out.append(f"--vm-bevel-hi: {theme['bevel-hi']};")
    out.append(f"--vm-bevel-lo: {theme['bevel-lo']};")
    return "\n".join(out)


def check() -> int:
    failures = 0
    for name, theme in (("dark", DARK), ("light", LIGHT)):
        print(f"== {name}")
        for fg, bg, minimum, note in PAIRS:
            r = ratio(get(theme, fg), get(theme, bg))
            ok = r >= minimum
            failures += not ok
            print(f"  {'ok  ' if ok else 'FAIL'} {r:5.2f} (min {minimum})  {fg:12} on {bg:12} {note}")
    print("all pairs pass" if not failures else f"{failures} pair(s) fail")
    return 1 if failures else 0


CSS_OUT = "resources/scripts/assets/css/theme-vars.css"


def css_file() -> str:
    ind = lambda block, n: "\n".join(" " * n + line for line in block.split("\n"))
    return (
        "/* Generated by brand/palette.py - do not edit by hand. */\n"
        "/* Dark is the default; light applies when chosen, or when the OS prefers it and no choice is saved. */\n"
        ":root {\n    color-scheme: dark;\n" + ind(css_vars(DARK), 4) + "\n}\n\n"
        ":root[data-theme='light'] {\n    color-scheme: light;\n" + ind(css_vars(LIGHT), 4) + "\n}\n\n"
        "@media (prefers-color-scheme: light) {\n"
        "    :root:not([data-theme]) {\n        color-scheme: light;\n" + ind(css_vars(LIGHT), 8) + "\n    }\n}\n"
    )


if __name__ == "__main__":
    if "--write" in sys.argv:
        code = check()
        if code == 0:
            from pathlib import Path
            out = Path(__file__).resolve().parent.parent / CSS_OUT
            out.write_text(css_file())
            print("wrote", CSS_OUT)
        sys.exit(code)
    sys.exit(check())
