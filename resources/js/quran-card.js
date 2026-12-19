/*
 * A verse as an image for social media (owner 2026-12-08, modelled on quran.com's "download"): drawn on a canvas in the
 * browser — nothing is sent to or stored on the server. Square (1080×1080, feeds) or story (1080×1920).
 * Deep malachite background with a faint eight-point-star lattice, a thin gold frame, the site's logo and name, the
 * surah and verse reference, the Arabic text with its verse-end sign, one translation, and the short link. A
 * post (normally 1080×1080) grows taller for a long verse so the meaning stays readable.
 */

const GOLD = '#E3B45A';
const SIZES = { square: [1080, 1080], story: [1080, 1920] };
const BN_FONT = `kalpurush, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Noto Sans Bengali', sans-serif`;
const AR_FONT = `'Amiri Quran', 'Amiri', 'Scheherazade New', serif`;

// The site logo the super admin chose (Appearance::LOGOS): base.blade.php puts its app icon on <html>. The original line
// drawing (data-logo-svg="1") is drawn colour-swapped; the full-colour emblem's icon already is a white tile.
const LOGO_ICON = document.documentElement.dataset.logoIcon || '/icons/icon-192.png';
const LOGO_IS_DRAWING = document.documentElement.dataset.logoSvg === '1';

let logoPromise = null;
function logo() {
    logoPromise ??= new Promise((resolve) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = LOGO_ICON;
    });
    return logoPromise;
}

let inverted = null;
/**
 * The logo with green and white swapped: every pixel is placed between the logo's green (→ white) and its white
 * (→ the green) by its lightness, so the anti-aliased edges stay smooth. Transparent corners stay transparent.
 */
function invertedLogo(img) {
    if (inverted) return inverted;
    const c = document.createElement('canvas');
    c.width = img.naturalWidth;
    c.height = img.naturalHeight;
    const x = c.getContext('2d');
    x.drawImage(img, 0, 0);
    const data = x.getImageData(0, 0, c.width, c.height);
    const p = data.data;
    // lightness of the logo's own green and of its white mark
    const lum = (i) => 0.2126 * p[i] + 0.7152 * p[i + 1] + 0.0722 * p[i + 2];
    const center = ((c.height >> 1) * c.width + 8) * 4;   // a point on the green background, near the left edge
    const g = [p[center], p[center + 1], p[center + 2]];
    const lg = lum(center);
    for (let i = 0; i < p.length; i += 4) {
        if (p[i + 3] === 0) continue;
        const t = Math.max(0, Math.min(1, (lum(i) - lg) / (255 - lg)));   // 0 = green, 1 = white
        p[i] = Math.round(255 + (g[0] - 255) * t);
        p[i + 1] = Math.round(255 + (g[1] - 255) * t);
        p[i + 2] = Math.round(255 + (g[2] - 255) * t);
    }
    x.putImageData(data, 0, 0);
    inverted = c;
    return c;
}

/** Break text into lines that fit `max` px with the context's current font. */
function wrap(ctx, text, max) {
    const words = text.split(/ +/).filter(Boolean);   // plain spaces only: a no-break space keeps the verse sign on its word
    const lines = [];
    let line = '';
    for (const w of words) {
        const next = line ? `${line} ${w}` : w;
        if (line && ctx.measureText(next).width > max) {
            lines.push(line);
            line = w;
        } else {
            line = next;
        }
    }
    if (line) lines.push(line);
    return lines;
}

function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.roundRect(x, y, w, h, r);
}

/** An eight-point star (khatam): two squares, one turned 45°. */
function star(ctx, x, y, r) {
    ctx.beginPath();
    for (let i = 0; i < 16; i++) {
        const ang = (Math.PI / 8) * i - Math.PI / 2;
        const rad = i % 2 === 0 ? r : r * 0.71;
        ctx.lineTo(x + rad * Math.cos(ang), y + rad * Math.sin(ang));
    }
    ctx.closePath();
}

/**
 * Islamic lattice (owner 2026-12-08: clearer, but never in the way of the text): eight-point stars on a grid, joined
 * by lines, with small diamonds between them. A soft dark veil in the middle keeps the text area calm.
 */
function pattern(ctx, W, H) {
    const step = 150;
    const r = 34;
    ctx.save();
    ctx.lineWidth = 1.6;
    for (let y = 0; y <= H + step; y += step) {
        for (let x = 0; x <= W + step; x += step) {
            ctx.strokeStyle = 'rgba(255,255,255,0.10)';
            star(ctx, x, y, r);
            ctx.stroke();
            star(ctx, x, y, r * 0.45);
            ctx.stroke();
            // links to the right and downward neighbours
            ctx.strokeStyle = 'rgba(255,255,255,0.07)';
            ctx.beginPath();
            ctx.moveTo(x + r, y); ctx.lineTo(x + step - r, y);
            ctx.moveTo(x, y + r); ctx.lineTo(x, y + step - r);
            ctx.stroke();
            // a gold diamond in the middle of each cell
            const cx = x + step / 2;
            const cy = y + step / 2;
            ctx.strokeStyle = 'rgba(227,180,90,0.16)';
            ctx.beginPath();
            ctx.moveTo(cx, cy - 22); ctx.lineTo(cx + 22, cy); ctx.lineTo(cx, cy + 22); ctx.lineTo(cx - 22, cy);
            ctx.closePath();
            ctx.stroke();
        }
    }
    ctx.restore();
    // veil: calmer behind the text, the lattice shows clearly towards the edges
    const veil = ctx.createRadialGradient(W / 2, H / 2, Math.min(W, H) * 0.15, W / 2, H / 2, Math.max(W, H) * 0.62);
    veil.addColorStop(0, 'rgba(6,45,33,0.72)');
    veil.addColorStop(1, 'rgba(6,45,33,0)');
    ctx.fillStyle = veil;
    ctx.fillRect(0, 0, W, H);
}

/** A small gold divider: line · diamond · line. */
function divider(ctx, cx, y, half = 90) {
    ctx.save();
    ctx.strokeStyle = GOLD;
    ctx.fillStyle = GOLD;
    ctx.globalAlpha = 0.85;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(cx - half, y); ctx.lineTo(cx - 16, y);
    ctx.moveTo(cx + 16, y); ctx.lineTo(cx + half, y);
    ctx.stroke();
    ctx.beginPath();
    ctx.moveTo(cx, y - 8); ctx.lineTo(cx + 8, y); ctx.lineTo(cx, y + 8); ctx.lineTo(cx - 8, y);
    ctx.closePath();
    ctx.fill();
    ctx.restore();
}

/**
 * @param {{arabic: string, translation: string, surah: string, ref: string, link: string, site: string, format?: 'square'|'story'}} d
 * @returns {Promise<HTMLCanvasElement>}
 */
export async function drawVerseCard(d) {
    const story = d.format === 'story';
    const W = 1080;
    // The page's fonts must be ready before drawing, or the canvas silently uses a fallback face.
    await Promise.all([
        document.fonts.load(`72px ${AR_FONT}`, d.arabic),
        document.fonts.load(`40px ${BN_FONT}`, d.translation || d.site),
        document.fonts.load(`bold 40px ${BN_FONT}`, d.site + d.surah),
    ].map((p) => p.catch(() => null)));
    const img = await logo();

    // --- measure first: a post grows taller for a long verse instead of shrinking the meaning into dust ---
    const top = story ? 200 : 100;                      // header line (stories: clear of the app's own top bar)
    const bodyTop = top + (story ? 125 : 90);
    const bottomSpace = story ? 290 : 140;              // room for the link under the text
    const maxW = W - 160;
    const base = story ? { ar: 90, tr: 50, arMin: 46, trMin: 38 } : { ar: 76, tr: 42, arMin: 42, trMin: 34 };
    const m = document.createElement('canvas').getContext('2d');
    const measure = (arPx, trPx) => {
        m.font = `${arPx}px ${AR_FONT}`;
        m.direction = 'rtl';
        const arLines = wrap(m, d.arabic, maxW);
        m.font = `${trPx}px ${BN_FONT}`;
        m.direction = 'ltr';
        const trLines = d.translation ? wrap(m, d.translation, maxW) : [];
        const arLh = arPx * 1.8;
        const trLh = trPx * 1.55;
        const gap = d.translation ? 36 + 30 + 40 : 0;   // gap · divider · gap
        return { arPx, trPx, arLines, trLines, arLh, trLh, height: arLines.length * arLh + gap + trLines.length * trLh };
    };
    let H = SIZES[d.format]?.[1] ?? 1080;
    const room = () => H - bottomSpace - bodyTop;
    let layout;
    // 1) short verses get bigger text; shrink towards the readable minimum
    for (let s = 1.3; s >= 0.3; s -= 0.025) {
        layout = measure(Math.round(Math.max(base.arMin, base.ar * s)), Math.round(Math.max(base.trMin, base.tr * s)));
        if (layout.height <= room() || (layout.arPx === base.arMin && layout.trPx === base.trMin)) break;
    }
    // 2) still too long: a post becomes taller (up to the story height)
    if (layout.height > room() && !story) H = Math.min(1920, Math.ceil(layout.height + bodyTop + bottomSpace));
    // 3) only the very longest verses go below the minimum, as little as needed
    for (let f = 0.975; layout.height > room() && f >= 0.6; f -= 0.025) {
        layout = measure(Math.round(base.arMin * f), Math.round(base.trMin * f));
    }

    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const ctx = canvas.getContext('2d');

    // background
    const bg = ctx.createLinearGradient(0, 0, W, H);
    bg.addColorStop(0, '#13684d');
    bg.addColorStop(0.55, '#0b4734');
    bg.addColorStop(1, '#052a1f');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);
    const glow = ctx.createRadialGradient(W * 0.2, H * 0.08, 0, W * 0.2, H * 0.08, W * 0.9);
    glow.addColorStop(0, 'rgba(255,255,255,0.12)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, H);
    pattern(ctx, W, H);

    // gold frame
    ctx.save();
    ctx.strokeStyle = GOLD;
    ctx.globalAlpha = 0.6;
    ctx.lineWidth = 2.5;
    roundRect(ctx, 32, 32, W - 64, H - 64, 36);
    ctx.stroke();
    ctx.globalAlpha = 0.25;
    ctx.lineWidth = 1.5;
    roundRect(ctx, 46, 46, W - 92, H - 92, 26);
    ctx.stroke();
    ctx.restore();

    // header: logo + site name (left), surah + reference (right)
    ctx.textBaseline = 'middle';
    if (img) {
        // The logo with its colours swapped (owner 2026-12-08): a white tile with the green mosque, so it stands out
        // on the green background. A soft shadow lifts it off the pattern.
        ctx.save();
        ctx.shadowColor = 'rgba(0,0,0,0.3)';
        ctx.shadowBlur = 16;
        ctx.shadowOffsetY = 4;
        ctx.fillStyle = '#ffffff';
        roundRect(ctx, 80, top - 34, 68, 68, 18);
        ctx.fill();
        ctx.restore();
        ctx.drawImage(LOGO_IS_DRAWING ? invertedLogo(img) : img, 80, top - 34, 68, 68);
    }
    ctx.fillStyle = '#ffffff';
    ctx.textAlign = 'left';
    ctx.direction = 'ltr';
    ctx.font = `bold 34px ${BN_FONT}`;
    ctx.fillText(d.site, img ? 166 : 80, top + 2);
    ctx.textAlign = 'right';
    ctx.font = `bold 34px ${BN_FONT}`;
    const refW = ctx.measureText(d.ref).width;
    ctx.fillStyle = GOLD;
    ctx.fillText(d.ref, W - 80, top + 2);
    ctx.fillStyle = '#ffffff';
    ctx.font = `bold 32px ${BN_FONT}`;
    ctx.fillText(d.surah, W - 80 - refW - 18, top + 2);

    // body, centred in its space
    let y = bodyTop + Math.max(0, (room() - layout.height) / 2);
    ctx.textAlign = 'center';
    ctx.fillStyle = '#ffffff';
    ctx.font = `${layout.arPx}px ${AR_FONT}`;
    ctx.direction = 'rtl';
    for (const line of layout.arLines) {
        ctx.fillText(line, W / 2, y + layout.arLh / 2);
        y += layout.arLh;
    }
    if (d.translation) {
        y += 36;
        divider(ctx, W / 2, y);
        y += 40;
        ctx.direction = 'ltr';
        ctx.font = `${layout.trPx}px ${BN_FONT}`;
        ctx.fillStyle = 'rgba(255,255,255,0.96)';
        for (const line of layout.trLines) {
            ctx.fillText(line, W / 2, y + layout.trLh / 2);
            y += layout.trLh;
        }
    }

    // footer: the short link
    ctx.direction = 'ltr';
    ctx.font = `600 28px ${BN_FONT}`;
    ctx.fillStyle = 'rgba(255,255,255,0.85)';
    ctx.fillText(d.link, W / 2, H - (story ? 220 : 88));
    return canvas;
}

export const canvasBlob = (canvas) => new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
