#!/usr/bin/env python3
"""Draw the default course background images (owner 2026-12-19) as SVG.

    python3 scripts/course-covers.py            # writes resources/art/course-covers/{slug}.svg
    scripts/course-covers-render.sh             # SVG -> public/images/courses/{slug}.webp (Chrome + cwebp)

No living beings are drawn (mosques, books, lanterns, landscapes only). Each scene is 1600x900; the homepage card shows
most of it, the course page header only the middle band, and the title sits bottom-left under a dark gradient — so the
main subject is kept centre-right and between y 250 and 650.
"""
import math
import os
import random

W, H = 1600, 900
OUT = os.path.join(os.path.dirname(__file__), '..', 'resources', 'art', 'course-covers')


def svg(defs, body):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}">'
            f'<defs>{defs}</defs>{body}</svg>\n')


def stars(seed, n, y_max, color='#fff8e1'):
    rnd = random.Random(seed)
    out = []
    for _ in range(n):
        x, y = rnd.uniform(0, W), rnd.uniform(0, y_max)
        r = rnd.choice([0.8, 1, 1.2, 1.6, 2.2])
        o = rnd.uniform(0.35, 0.95) * (1 - y / (y_max * 1.25))
        out.append(f'<circle cx="{x:.0f}" cy="{y:.0f}" r="{r}" fill="{color}" opacity="{o:.2f}"/>')
    for _ in range(6):
        x, y = rnd.uniform(80, W - 80), rnd.uniform(20, y_max * 0.7)
        s = rnd.uniform(5, 9)
        out.append(f'<path d="M{x:.0f} {y - s:.0f}L{x + s * .22:.1f} {y:.0f}L{x:.0f} {y + s:.0f}L{x - s * .22:.1f} {y:.0f}Z'
                   f'M{x - s:.0f} {y:.0f}L{x:.0f} {y + s * .22:.1f}L{x + s:.0f} {y:.0f}L{x:.0f} {y - s * .22:.1f}Z" fill="{color}" opacity=".8"/>')
    return ''.join(out)


def arch(x0, x1, ys, yb, rise):
    """Pointed (Islamic) arch from x0..x1, springing at ys, apex rise above, down to yb."""
    cx = (x0 + x1) / 2
    k = rise * 0.62
    return (f'M{x0} {yb}V{ys}C{x0} {ys - k} {cx - (x1 - x0) * .18} {ys - rise * .92} {cx} {ys - rise}'
            f'C{cx + (x1 - x0) * .18} {ys - rise * .92} {x1} {ys - k} {x1} {ys}V{yb}Z')


def dome(x, y, w, h):
    return (f'M{x - w} {y}C{x - w * 1.08} {y - h * .75} {x - w * .32} {y - h * .92} {x} {y - h}'
            f'C{x + w * .32} {y - h * .92} {x + w * 1.08} {y - h * .75} {x + w} {y}Z')


def crescent(x, y, r, fill):
    return (f'<mask id="moon"><circle cx="{x}" cy="{y}" r="{r}" fill="#fff"/>'
            f'<circle cx="{x + r * .42}" cy="{y - r * .18}" r="{r * .86}" fill="#000"/></mask>'
            f'<radialGradient id="moonglow"><stop offset="0" stop-color="{fill}" stop-opacity=".22"/>'
            f'<stop offset="1" stop-color="{fill}" stop-opacity="0"/></radialGradient>'
            f'<circle cx="{x}" cy="{y}" r="{r * 3}" fill="url(#moonglow)"/>'
            f'<circle cx="{x}" cy="{y}" r="{r}" fill="{fill}" mask="url(#moon)"/>')


def finial(x, y, h, color):
    return (f'<line x1="{x}" y1="{y}" x2="{x}" y2="{y - h}" stroke="{color}" stroke-width="3"/>'
            f'<circle cx="{x}" cy="{y - h * .45}" r="4" fill="{color}"/>'
            f'<path d="M{x - 6} {y - h - 2}a7 7 0 1 0 12 0a5.5 5.5 0 1 1 -12 0z" fill="{color}"/>')


def minaret(x, base, top, w, color, accent):
    s = [f'<rect x="{x - w / 2}" y="{top}" width="{w}" height="{base - top}" fill="{color}"/>']
    for f in (0.30, 0.62):
        by = top + (base - top) * f
        s.append(f'<rect x="{x - w * .9}" y="{by}" width="{w * 1.8}" height="9" rx="2" fill="{color}"/>')
        s.append(f'<rect x="{x - w * .75}" y="{by - 14}" width="{w * 1.5}" height="14" fill="{color}"/>')
        for i in range(3):
            s.append(f'<rect x="{x - w * .5 + i * w * .38}" y="{by - 11}" width="{w * .16}" height="8" fill="{accent}" opacity=".9"/>')
    s.append(f'<path d="M{x - w * .62} {top}L{x} {top - w * 2.6}L{x + w * .62} {top}Z" fill="{color}"/>')
    s.append(finial(x, top - w * 2.6, 26, color))
    return ''.join(s)


def palm(x, y, h, lean, color, scale=1.0):
    tx, ty = x + lean, y - h
    trunk = (f'<path d="M{x - 9 * scale} {y}Q{x + lean * .35} {y - h * .55} {tx - 3 * scale} {ty}'
             f'L{tx + 3 * scale} {ty}Q{x + lean * .35 + 12 * scale} {y - h * .55} {x + 9 * scale} {y}Z" fill="{color}"/>')
    leaves = []
    for ang, ln in ((-170, 150), (-140, 165), (-110, 120), (-70, 125), (-40, 165), (-10, 150), (-200, 110), (20, 115)):
        a = math.radians(ang)
        ln *= scale
        ex, ey = tx + math.cos(a) * ln, ty + math.sin(a) * ln * .55 + ln * .35
        mx, my = tx + math.cos(a) * ln * .55, ty + math.sin(a) * ln * .55 - 22 * scale
        nx, ny = -(ey - ty), (ex - tx)
        nl = math.hypot(nx, ny) or 1
        nx, ny = nx / nl * 13 * scale, ny / nl * 13 * scale
        leaves.append(f'<path d="M{tx:.1f} {ty:.1f}Q{mx + nx:.1f} {my + ny:.1f} {ex:.1f} {ey:.1f}'
                      f'Q{mx - nx:.1f} {my - ny:.1f} {tx:.1f} {ty:.1f}Z" fill="{color}"/>')
    return trunk + ''.join(leaves)


def lantern(x, y, s, glow=True, body='#1a1208', light='#ffd27a'):
    out = [f'<line x1="{x}" y1="0" x2="{x}" y2="{y - 34 * s}" stroke="{body}" stroke-width="{2 * s}" opacity=".85"/>']
    if glow:
        out.append(f'<circle cx="{x}" cy="{y}" r="{90 * s}" fill="url(#lampglow)"/>')
    out.append(f'<path d="M{x - 10 * s} {y - 34 * s}h{20 * s}l{6 * s} {10 * s}h{-32 * s}z" fill="{body}"/>')
    out.append(f'<path d="M{x - 22 * s} {y - 22 * s}Q{x} {y - 36 * s} {x + 22 * s} {y - 22 * s}L{x + 18 * s} {y + 18 * s}'
               f'Q{x} {y + 30 * s} {x - 18 * s} {y + 18 * s}Z" fill="{light}"/>')
    for dx in (-11, 0, 11):
        out.append(f'<line x1="{x + dx * s}" y1="{y - 26 * s}" x2="{x + dx * .8 * s}" y2="{y + 22 * s}" stroke="{body}" stroke-width="{2.2 * s}" opacity=".7"/>')
    out.append(f'<path d="M{x - 16 * s} {y + 20 * s}h{32 * s}l{-8 * s} {12 * s}h{-16 * s}z" fill="{body}"/>')
    out.append(f'<line x1="{x}" y1="{y + 32 * s}" x2="{x}" y2="{y + 46 * s}" stroke="{body}" stroke-width="{2 * s}"/>')
    return ''.join(out)


STAR8 = ('<pattern id="star8" width="80" height="80" patternUnits="userSpaceOnUse">'
         '<g fill="none" stroke="#ffffff" stroke-width="1.2">'
         '<path d="M40 8 49 31 72 40 49 49 40 72 31 49 8 40 31 31Z"/>'
         '<rect x="22" y="22" width="36" height="36" transform="rotate(45 40 40)"/>'
         '<rect x="22" y="22" width="36" height="36"/><circle cx="40" cy="40" r="6"/></g></pattern>')


# --- সীরাত: Madinah at dusk ------------------------------------------------------------------------------------
def seerat():
    defs = ('<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">'
            '<stop offset="0" stop-color="#0a2433"/><stop offset=".38" stop-color="#1b4f5c"/>'
            '<stop offset=".66" stop-color="#c9794a"/><stop offset=".8" stop-color="#f2b866"/><stop offset="1" stop-color="#f7d99a"/></linearGradient>'
            '<radialGradient id="sun" cx="1040" cy="640" r="420" gradientUnits="userSpaceOnUse">'
            '<stop offset="0" stop-color="#fff1c4" stop-opacity=".95"/><stop offset=".25" stop-color="#ffd27e" stop-opacity=".6"/>'
            '<stop offset="1" stop-color="#ffb35c" stop-opacity="0"/></radialGradient>'
            '<linearGradient id="dune1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#8a5a44"/><stop offset="1" stop-color="#5b3a31"/></linearGradient>'
            '<linearGradient id="dune2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3b2a2a"/><stop offset="1" stop-color="#1d1718"/></linearGradient>'
            '<linearGradient id="greendome" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#145c43"/>'
            '<stop offset=".45" stop-color="#2f9a6e"/><stop offset="1" stop-color="#0f4a36"/></linearGradient>')
    b = ['<rect width="1600" height="900" fill="url(#sky)"/>', stars(11, 140, 420),
         crescent(1330, 150, 46, '#fff3d0'), '<circle cx="1040" cy="640" r="420" fill="url(#sun)"/>',
         '<circle cx="1040" cy="640" r="70" fill="#fff4d6" opacity=".9"/>',
         '<path d="M0 600L140 540 260 575 420 500 560 560 700 520 820 585 980 540 1120 590 1260 520 1420 570 1600 530V900H0Z" fill="#6e4a46" opacity=".55"/>',
         '<path d="M0 640Q300 590 620 640T1250 630 1600 620V900H0Z" fill="url(#dune1)" opacity=".85"/>']
    c = '#14262a'
    city = [f'<rect x="720" y="560" width="620" height="120" fill="{c}"/>',
            f'<path d="{dome(840, 562, 38, 52)}" fill="{c}"/>', f'<path d="{dome(1220, 562, 34, 46)}" fill="{c}"/>',
            f'<path d="{dome(1300, 562, 26, 36)}" fill="{c}"/>', f'<path d="{dome(780, 562, 24, 32)}" fill="{c}"/>']
    for i in range(14):
        x = 740 + i * 42
        city.append(f'<path d="{arch(x, x + 26, 612, 660, 26)}" fill="#f5c477" opacity=".55"/>')
    city += [f'<rect x="985" y="470" width="110" height="95" fill="{c}"/>',
             f'<rect x="975" y="462" width="130" height="14" fill="{c}"/>',
             f'<path d="{dome(1040, 466, 62, 110)}" fill="url(#greendome)"/>',
             '<path d="M1006 430Q1022 380 1040 360" stroke="#7fe0b2" stroke-width="5" fill="none" opacity=".55" stroke-linecap="round"/>',
             finial(1040, 356, 40, '#e9c46a')]
    for i in range(4):
        city.append(f'<path d="{arch(997 + i * 24, 1013 + i * 24, 520, 545, 16)}" fill="#f7cf86" opacity=".7"/>')
    city += [minaret(690, 680, 330, 26, c, '#f2c27a'), minaret(1420, 680, 360, 24, c, '#f2c27a'),
             minaret(905, 680, 430, 20, c, '#f2c27a'), minaret(1165, 680, 410, 20, c, '#f2c27a')]
    b += city
    b += ['<path d="M0 700Q260 650 560 690T1120 690 1600 670V900H0Z" fill="url(#dune2)"/>',
          palm(150, 760, 300, 40, '#101818', 1.1), palm(330, 740, 220, -30, '#121b1b', .85),
          palm(1530, 770, 310, -45, '#0f1717', 1.15), palm(1390, 760, 200, 25, '#121b1b', .75),
          '<rect y="760" width="1600" height="140" fill="#0d1414"/>']
    return svg(defs, ''.join(b))


# --- তাফসির: an open book on a reading stand under light ------------------------------------------------------
def tafsir():
    defs = ('<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b2b2b"/>'
            '<stop offset="1" stop-color="#103d36"/></linearGradient>' + STAR8 +
            '<radialGradient id="halo" cx="1060" cy="420" r="560" gradientUnits="userSpaceOnUse">'
            '<stop offset="0" stop-color="#ffe3a3" stop-opacity=".75"/><stop offset=".35" stop-color="#f3c46e" stop-opacity=".28"/>'
            '<stop offset="1" stop-color="#0b2b2b" stop-opacity="0"/></radialGradient>'
            '<linearGradient id="ray" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff2c8" stop-opacity=".0"/>'
            '<stop offset=".4" stop-color="#fff2c8" stop-opacity=".22"/><stop offset="1" stop-color="#fff2c8" stop-opacity="0"/></linearGradient>'
            '<linearGradient id="page" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#f3e6c6"/><stop offset=".85" stop-color="#fbf4e2"/>'
            '<stop offset="1" stop-color="#d9c79f"/></linearGradient>'
            '<linearGradient id="page2" x1="1" y1="0" x2="0" y2="0"><stop offset="0" stop-color="#f3e6c6"/><stop offset=".85" stop-color="#fbf4e2"/>'
            '<stop offset="1" stop-color="#d9c79f"/></linearGradient>'
            '<linearGradient id="wood" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7a4a26"/><stop offset="1" stop-color="#3b2112"/></linearGradient>'
            '<radialGradient id="lampglow"><stop offset="0" stop-color="#ffd27a" stop-opacity=".55"/><stop offset="1" stop-color="#ffd27a" stop-opacity="0"/></radialGradient>')
    b = ['<rect width="1600" height="900" fill="url(#sky)"/>',
         '<rect width="1600" height="900" fill="url(#star8)" opacity=".07"/>',
         f'<path d="{arch(760, 1360, 360, 900, 300)}" fill="#0e4a40" stroke="#c9a25a" stroke-opacity=".5" stroke-width="6"/>',
         f'<path d="{arch(800, 1320, 380, 900, 270)}" fill="url(#star8)" opacity=".12"/>',
         '<circle cx="1060" cy="420" r="560" fill="url(#halo)"/>',
         '<path d="M960 0L1160 0 1300 900 820 900Z" fill="url(#ray)"/>',
         '<path d="M1010 0L1070 0 1150 900 940 900Z" fill="url(#ray)" opacity=".8"/>']
    b += ['<path d="M900 780L1180 470 1210 488 935 800Z" fill="url(#wood)"/>',
          '<path d="M1220 780L940 470 910 488 1185 800Z" fill="url(#wood)"/>',
          '<rect x="880" y="790" width="360" height="22" rx="8" fill="#3b2112"/>']
    b += ['<path d="M1060 520C1000 470 900 455 805 470L820 640C910 628 1000 640 1060 690Z" fill="#1f5c4e"/>',
          '<path d="M1060 520C1120 470 1220 455 1315 470L1300 640C1210 628 1120 640 1060 690Z" fill="#1f5c4e"/>',
          '<path d="M1058 512C1000 462 905 450 815 462L828 628C915 618 1000 628 1058 676Z" fill="url(#page)"/>',
          '<path d="M1062 512C1120 462 1215 450 1305 462L1292 628C1205 618 1120 628 1062 676Z" fill="url(#page2)"/>',
          '<path d="M1060 512V676" stroke="#b89a64" stroke-width="3"/>']
    for i in range(7):  # decorative line frames only — no script is drawn
        y = 492 + i * 20
        b.append(f'<path d="M{850 + i * 2} {y + 4 - i * 0.6}Q960 {y - 14} 1040 {y + 14}" stroke="#7a6a4a" stroke-width="2.4" fill="none" opacity=".45" stroke-dasharray="{14 + i % 3 * 6} 7"/>')
        b.append(f'<path d="M1080 {y + 14}Q1160 {y - 14} {1270 - i * 2} {y + 4 - i * 0.6}" stroke="#7a6a4a" stroke-width="2.4" fill="none" opacity=".45" stroke-dasharray="{18 - i % 3 * 4} 7"/>')
    b += ['<path d="M1040 684Q1050 760 1032 800" stroke="#b33a3a" stroke-width="7" fill="none" stroke-linecap="round"/>']
    b += [lantern(560, 300, 1.6), lantern(1480, 230, 1.2),
          '<rect y="812" width="1600" height="88" fill="#0a2420"/>', stars(5, 40, 280, '#ffe9b0')]
    return svg(defs, ''.join(b))


# --- জুমার বয়ান: mosque interior with mihrab and minbar ------------------------------------------------------------
def jummah():
    defs = ('<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a1d14"/>'
            '<stop offset=".6" stop-color="#4a3122"/><stop offset="1" stop-color="#2a1a12"/></linearGradient>' + STAR8 +
            '<radialGradient id="warm" cx="980" cy="430" r="620" gradientUnits="userSpaceOnUse">'
            '<stop offset="0" stop-color="#ffd58a" stop-opacity=".55"/><stop offset="1" stop-color="#ffd58a" stop-opacity="0"/></radialGradient>'
            '<linearGradient id="mihrab" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#16594a"/><stop offset="1" stop-color="#0c3a30"/></linearGradient>'
            '<linearGradient id="gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f3d48a"/><stop offset="1" stop-color="#b9862f"/></linearGradient>'
            '<linearGradient id="minbar" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#5c3720"/><stop offset="1" stop-color="#8a5a33"/></linearGradient>'
            '<radialGradient id="lampglow"><stop offset="0" stop-color="#ffcf73" stop-opacity=".6"/><stop offset="1" stop-color="#ffcf73" stop-opacity="0"/></radialGradient>')
    b = ['<rect width="1600" height="900" fill="url(#sky)"/>']
    for x in range(-40, 1640, 190):
        b.append(f'<path d="{arch(x + 20, x + 170, 330, 720, 150)}" fill="#1c130d" opacity=".75"/>')
        b.append(f'<rect x="{x - 4}" y="300" width="28" height="420" fill="#5b4030"/>')
        b.append(f'<rect x="{x - 12}" y="296" width="44" height="14" fill="#6e4f3b"/>')
    b += ['<rect y="150" width="1600" height="40" fill="#6e4f3b" opacity=".6"/>',
          '<rect y="190" width="1600" height="30" fill="url(#star8)" opacity=".25"/>',
          '<circle cx="980" cy="430" r="620" fill="url(#warm)"/>']
    b += [f'<path d="{arch(830, 1130, 360, 720, 230)}" fill="url(#gold)"/>',
          f'<path d="{arch(852, 1108, 372, 720, 208)}" fill="url(#mihrab)"/>',
          f'<path d="{arch(890, 1070, 420, 720, 150)}" fill="url(#star8)" opacity=".28"/>',
          f'<path d="{arch(890, 1070, 420, 720, 150)}" fill="none" stroke="#f3d48a" stroke-width="3" opacity=".7"/>',
          '<rect x="815" y="140" width="330" height="40" rx="4" fill="#0c3a30" stroke="#d9b25e" stroke-width="3"/>']
    for i in range(9):
        b.append(f'<circle cx="{840 + i * 35}" cy="160" r="6" fill="#e6c477" opacity=".8"/>')
    mb = ['<path d="M1170 720V430h80v290Z" fill="url(#minbar)"/>',
          f'<path d="{dome(1210, 432, 46, 70)}" fill="url(#gold)"/>', finial(1210, 362, 26, '#e6c477'),
          '<path d="M1166 430h88v10h-88z" fill="#3b2314"/>',
          '<path d="M1250 720V470L1460 720Z" fill="url(#minbar)"/>',
          '<path d="M1250 470L1460 720" stroke="#3b2314" stroke-width="10"/>']
    for i in range(8):
        x = 1262 + i * 25
        y = 486 + i * 30
        mb.append(f'<line x1="{x}" y1="{y}" x2="{x}" y2="{y - 70}" stroke="#3b2314" stroke-width="5"/>')
    mb.append('<path d="M1255 410L1468 660" stroke="#3b2314" stroke-width="8"/>')
    mb.append(f'<path d="{arch(1186, 1234, 560, 720, 50)}" fill="#24150c"/>')
    b += mb
    b.append('<path d="M0 720H1600V900H0Z" fill="#5a1f1f"/>')
    for i in range(6):
        y0 = 720 + i * i * 6 + i * 10
        b.append(f'<rect x="0" y="{y0}" width="1600" height="{4 + i * 2}" fill="#c9a25a" opacity=".55"/>')
    for i in range(-14, 30):
        b.append(f'<line x1="{980 + i * 18}" y1="720" x2="{980 + i * 100}" y2="900" stroke="#3d1414" stroke-width="3" opacity=".6"/>')
    b += [lantern(420, 330, 1.5), lantern(700, 260, 1.15), lantern(1360, 280, 1.15), lantern(1560, 360, 1.5),
          lantern(160, 420, 1.8)]
    return svg(defs, ''.join(b))


# --- মহিলাদের হালাকাহ: a calm study room at dawn — lattice window, cushions in a circle, books -----------------
def halakah():
    defs = ('<linearGradient id="sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#173f45"/>'
            '<stop offset="1" stop-color="#235055"/></linearGradient>' + STAR8 +
            '<linearGradient id="dawn" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffd7b0"/>'
            '<stop offset=".55" stop-color="#f7b7a3"/><stop offset="1" stop-color="#f6e2b8"/></linearGradient>'
            '<radialGradient id="beam" cx="1060" cy="380" r="700" gradientUnits="userSpaceOnUse">'
            '<stop offset="0" stop-color="#ffe9c9" stop-opacity=".55"/><stop offset="1" stop-color="#ffe9c9" stop-opacity="0"/></radialGradient>'
            '<pattern id="lattice" width="46" height="46" patternUnits="userSpaceOnUse">'
            '<rect width="46" height="46" fill="#123236"/>'
            '<circle cx="23" cy="23" r="15" fill="#ffd9b8"/><circle cx="0" cy="0" r="8" fill="#ffd9b8"/>'
            '<circle cx="46" cy="0" r="8" fill="#ffd9b8"/><circle cx="0" cy="46" r="8" fill="#ffd9b8"/><circle cx="46" cy="46" r="8" fill="#ffd9b8"/>'
            '<path d="M23 8 27 19 38 23 27 27 23 38 19 27 8 23 19 19Z" fill="#123236"/></pattern>'
            '<radialGradient id="lampglow"><stop offset="0" stop-color="#ffd9a0" stop-opacity=".55"/><stop offset="1" stop-color="#ffd9a0" stop-opacity="0"/></radialGradient>')
    b = ['<rect width="1600" height="900" fill="url(#sky)"/>',
         '<rect width="1600" height="900" fill="url(#star8)" opacity=".06"/>',
         f'<path d="{arch(800, 1320, 330, 700, 250)}" fill="#0e2a2d"/>',
         f'<path d="{arch(830, 1290, 345, 690, 225)}" fill="url(#dawn)"/>',
         f'<path d="{arch(830, 1290, 345, 690, 225)}" fill="url(#lattice)" opacity=".92"/>',
         f'<path d="{arch(830, 1290, 345, 690, 225)}" fill="none" stroke="#d8b26a" stroke-width="5" opacity=".7"/>',
         '<path d="M1060 120V690M830 420H1290" stroke="#0e2a2d" stroke-width="14"/>',
         '<circle cx="1060" cy="380" r="700" fill="url(#beam)"/>',
         '<path d="M840 690L640 900H1480L1280 690Z" fill="#ffe9c9" opacity=".10"/>',
         '<rect y="690" width="1600" height="210" fill="#1b3b3d"/>',
         '<ellipse cx="1060" cy="800" rx="520" ry="80" fill="#8a3e46" opacity=".55"/>',
         '<ellipse cx="1060" cy="800" rx="470" ry="66" fill="none" stroke="#e3b867" stroke-width="4" opacity=".55"/>',
         '<ellipse cx="1060" cy="800" rx="420" ry="54" fill="url(#star8)" opacity=".12"/>']
    for ang in range(0, 360, 40):  # cushions in a circle: the halaqah, without drawing anyone
        a = math.radians(ang)
        cx, cy = 1060 + math.cos(a) * 420, 800 + math.sin(a) * 62
        s = 0.75 + (math.sin(a) + 1) * 0.18
        col = ['#2f7a6b', '#c0716b', '#d7a454'][ang // 40 % 3]
        b.append(f'<ellipse cx="{cx:.0f}" cy="{cy:.0f}" rx="{58 * s:.0f}" ry="{20 * s:.0f}" fill="{col}"/>')
        b.append(f'<ellipse cx="{cx:.0f}" cy="{cy - 6 * s:.0f}" rx="{50 * s:.0f}" ry="{13 * s:.0f}" fill="#ffffff" opacity=".14"/>')
    b += ['<path d="M960 790h200l-14 26h-172z" fill="#5a3620"/>', '<rect x="950" y="778" width="220" height="14" rx="4" fill="#7a4a2a"/>',
          '<rect x="985" y="752" width="110" height="18" rx="3" fill="#2a6b5d"/>', '<rect x="985" y="752" width="110" height="5" fill="#e3c37a"/>',
          '<rect x="995" y="736" width="96" height="16" rx="3" fill="#a24a4a"/>', '<rect x="995" y="736" width="96" height="4" fill="#e3c37a"/>',
          '<rect x="1004" y="722" width="80" height="14" rx="3" fill="#2d4a6b"/>',
          '<path d="M1110 770l26-36 26 36z" fill="#7a4a2a"/>',
          '<path d="M1136 736c-14-8-30-8-40-4l6 26c10-2 22 0 34 8z" fill="#f6ebcf"/>', '<path d="M1136 736c14-8 30-8 40-4l-6 26c-10-2-22 0-34 8z" fill="#efe1bc"/>']
    b += [lantern(520, 300, 1.7), lantern(330, 200, 1.1), lantern(1500, 260, 1.35),
          '<path d="M240 700h90l-12 70h-66z" fill="#7a4a2a"/>', palm(285, 700, 120, 6, '#2c6a52', .55),
          stars(21, 25, 260, '#ffe6c2')]
    return svg(defs, ''.join(b))


if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    for name, fn in (('seerat', seerat), ('tafsir', tafsir), ('jummah', jummah), ('halakah', halakah)):
        with open(os.path.join(OUT, name + '.svg'), 'w') as fh:
            fh.write(fn())
        print('wrote', name)
