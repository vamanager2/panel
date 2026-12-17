#!/usr/bin/env python3
"""
Generates the VAManager 2.0 icon set from the pixel grids below.

    python3 brand/generate.py        (run from the panel repo root, needs Pillow)

Outputs:
    public/favicons/icon.svg            vector icon (32x32 grid, crisp edges); also the navbar/login logo
    public/favicons/icon-16.svg         16x16 grid variant for tiny sizes
    public/favicons/*.png, favicon.ico  raster favicons (nearest-neighbour only)

Everything goes in public/favicons, which is tracked in git. public/assets is build output (gitignored,
rebuilt by webpack), so files written there never reach the Docker image.

The 32px grid is the original VAManager "V" icon; the 2.0 badge is added on top.
All artwork is original; no third-party assets.
"""
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parent.parent

PALETTE = {
    "b": "#121316",  # outer edge
    "c": "#3c4048",  # bevel highlight (top/left)
    "d": "#2a2d33",  # slate face
    "e": "#1e2025",  # bevel shadow (bottom/right)
    "f": "#84c456",  # V highlight
    "g": "#3a6622",  # V shadow
    "h": "#beffd6",  # spark highlight
    "i": "#2fbf71",  # spark
    "j": "#5d9b3a",  # V body
    "k": "#6fb546",  # badge face (accent)
    "m": "#121316",  # badge glyph
}

ICON_32 = """
...bbbbbbbbbbbbbbbbbbbbbbbbbb...
..cccccccccccccccccccccccccccc..
.cdddddddddddddddddddddddddddde.
bcddddddddddddddddddddddddddddeb
bcddddddddddddddddddddddddddddeb
bcddddddddddddddddddddddddddddeb
bcddffffgddddddhiddddddffffgddeb
bcddfjjjgddddddiiddddddfjjjgddeb
bcddfjjjgddddddddddddddfjjjgddeb
bcddfjjjgddddddddddddddfjjjgddeb
bcddggffffgddddddddddffffgggddeb
bcddddfjjjgddddddddddfjjjgddddeb
bcddddfjjjgddddddddddfjjjgddddeb
bcddddfjjjgddddddddddfjjjgddddeb
bcddddggffffgddddddffffgggddddeb
bcddddddfjjjgddddddfjjjgddddddeb
bcddddddfjjjgddddddfjjjgddddddeb
bcddddddfjjjgddddddfjjjgddddddeb
bcddddddggffffgddffffgggddddddeb
bcddddddddfjjjgddfjjjgddddddddeb
bcddddddddfjjjgddfjjjgddddddddeb
bcddddddddfjjjgddfjjjgddddddddeb
bcddddddddggfffffffgggddddddddeb
bcddddddddddfjjfjjjgddddddddddeb
bcddddddddddfjjfjjjgddddddddddeb
bcddddddddddfjjfjjjgddddddddddeb
bcddddddddddggggggggddddddddddeb
bcddddddddddddddddddddddddddddeb
bcddddddddddddddddddddddddddddeb
.cdddddddddddddddddddddddddddde.
..eeeeeeeeeeeeeeeeeeeeeeeeeeee..
...bbbbbbbbbbbbbbbbbbbbbbbbbb...
"""

# "2.0" badge, drawn over the bottom-right corner of the 32px grid at (19, 22).
BADGE_32 = """
bbbbbbbbbbbbb
bkkkkkkkkkkkb
bkmmmkkkmmmkb
bkkkmkkkmkmkb
bkmmmkkkmkmkb
bkmkkkkkmkmkb
bkmmmkmkmmmkb
bkkkkkkkkkkkb
bbbbbbbbbbbbb
"""
BADGE_32_AT = (19, 22)

ICON_16 = """
.bbbbbbbbbbbbbb.
bccccccccccccceb
bcddddddddddddeb
bcdffgddddffgdeb
bcdfjgddddfjgdeb
bcddffgddffgddeb
bcddfjgddfjgddeb
bcdddffgffgdddeb
bcdddfjgfjgdddeb
bcddddffgddbbbbb
bcddddfjgddbkkkb
bcdddddggddbbbkb
bcdddddddddbkkkb
bcdddddddddbkbbb
beeeeeeeeeebkkkb
.bbbbbbbbbbbbbbb
"""


def grid(text: str) -> list[str]:
    return [row for row in text.strip("\n").split("\n")]


def compose_32() -> list[list[str]]:
    base = [list(r) for r in grid(ICON_32)]
    bx, by = BADGE_32_AT
    for dy, row in enumerate(grid(BADGE_32)):
        for dx, ch in enumerate(row):
            y, x = by + dy, bx + dx
            if ch != "." and y < len(base) and x < len(base[y]):
                base[y][x] = ch
    return base


def to_svg(px: list[list[str]]) -> str:
    h, w = len(px), len(px[0])
    rects = []
    for y, row in enumerate(px):
        x = 0
        while x < w:
            ch = row[x]
            run = 1
            while x + run < w and row[x + run] == ch:
                run += 1
            if ch != ".":
                rects.append(f'<rect x="{x}" y="{y}" width="{run}" height="1" fill="{PALETTE[ch]}"/>')
            x += run
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {w} {h}" '
        f'shape-rendering="crispEdges">\n<title>VAManager 2.0</title>\n'
        + "\n".join(rects)
        + "\n</svg>\n"
    )


def to_image(px: list[list[str]]) -> Image.Image:
    h, w = len(px), len(px[0])
    im = Image.new("RGBA", (w, h), (0, 0, 0, 0))
    for y, row in enumerate(px):
        for x, ch in enumerate(row):
            if ch != ".":
                c = PALETTE[ch]
                im.putpixel((x, y), (int(c[1:3], 16), int(c[3:5], 16), int(c[5:7], 16), 255))
    return im


def scaled(src: Image.Image, size: int) -> Image.Image:
    """Nearest-neighbour scale. Non-integer factors are padded so pixels stay square."""
    factor = max(1, size // src.width)
    big = src.resize((src.width * factor, src.height * factor), Image.NEAREST)
    if big.width == size:
        return big
    canvas = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    off = (size - big.width) // 2
    canvas.paste(big, (off, off))
    return canvas


def main() -> None:
    px32 = compose_32()
    px16 = [list(r) for r in grid(ICON_16)]
    for rows, name in ((px32, "32"), (px16, "16")):
        assert all(len(r) == len(rows) for r in rows), f"{name}px grid is not square"

    im32, im16 = to_image(px32), to_image(px16)
    fav = ROOT / "public/favicons"
    for old in fav.glob("*"):
        old.unlink()
    im16.save(fav / "favicon-16x16.png")
    im32.save(fav / "favicon-32x32.png")
    for size, name in ((96, "favicon-96x96.png"), (180, "apple-touch-icon.png"),
                       (192, "android-chrome-192x192.png"), (512, "android-chrome-512x512.png")):
        scaled(im32, size).save(fav / name)
    im32.save(fav / "favicon.ico", sizes=[(16, 16), (32, 32)], append_images=[im16])
    (fav / "icon.svg").write_text(to_svg(px32))
    (fav / "icon-16.svg").write_text(to_svg(px16))
    (fav / "manifest.json").write_text(
        '{\n  "name": "VAManager 2.0",\n  "short_name": "VAManager",\n'
        '  "icons": [\n'
        '    { "src": "/favicons/android-chrome-192x192.png", "sizes": "192x192", "type": "image/png" },\n'
        '    { "src": "/favicons/android-chrome-512x512.png", "sizes": "512x512", "type": "image/png" }\n'
        '  ],\n  "theme_color": "#1b1d21",\n  "background_color": "#1b1d21",\n  "display": "standalone"\n}\n'
    )
    print("icons written")


if __name__ == "__main__":
    main()
