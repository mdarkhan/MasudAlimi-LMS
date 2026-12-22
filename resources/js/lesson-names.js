/*
 * Reads a class number, a date and a topic out of a recording's file name or a video's title (bulk class upload).
 * Pure functions, no DOM — tested by `npm test`. Everything found is only a suggestion the admin sees before uploading.
 */

const MONTHS = ['জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর']
    .map((m) => m.normalize('NFC'));
const SITE = ['মাসউদ আলিমী', 'masud alimi', 'masudalimi'].map((s) => s.normalize('NFC'));

export const latinDigits = (s) => String(s).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
export const bengaliDigits = (s) => String(s).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
const escape = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const iso = (y, m, d) => {
    const t = new Date(Date.UTC(+y, +m - 1, +d));
    return t.getUTCFullYear() === +y && t.getUTCMonth() === +m - 1 && t.getUTCDate() === +d
        ? t.toISOString().slice(0, 10) : null;
};

/** The first real date in the text, and the text without it. */
function takeDate(text) {
    const patterns = [
        [/(?<!\d)(20\d\d)[-.\/ ](\d{1,2})[-.\/ ](\d{1,2})(?!\d)/, (m) => iso(m[1], m[2], m[3])],
        [/(?<!\d)(\d{1,2})[-.\/ ](\d{1,2})[-.\/ ](20\d\d)(?!\d)/, (m) => iso(m[3], m[2], m[1])],
        [/(?<!\d)(20\d\d)(\d\d)(\d\d)(?!\d)/, (m) => iso(m[1], m[2], m[3])],
        [new RegExp(`(?<!\\d)(\\d{1,2})\\s*(${MONTHS.join('|')})[,\\s]*(20\\d\\d)(?!\\d)`, 'u'), (m) => iso(m[3], MONTHS.indexOf(m[2]) + 1, m[1])],
    ];
    for (const [re, build] of patterns) {
        const m = text.match(re);
        const date = m && build(m);
        if (date) {
            // A phone's file name carries the time of day too: "at 10.30.15 AM", "103015".
            const rest = (text.slice(0, m.index) + ' ' + text.slice(m.index + m[0].length))
                .replace(/(?:\bat\s+)?(?<!\d)\d{1,2}[.:-]\d{2}[.:-]\d{2}(?!\d)(?:\s*[ap]m\b)?/i, ' ')
                .replace(/(?<!\d)\d{6}(?!\d)/, ' ');
            return { date, rest };
        }
    }
    return { date: null, rest: text };
}

const tidy = (s) => s.replace(/\(\s*\)|\[\s*\]/g, ' ').replace(/\s+/g, ' ').replace(/^[\s\-–—:|.,।#]+|[\s\-–—:|,#]+$/gu, '');

/**
 * @param {string} name       a file name or a video title
 * @param {string[]} courseNames  the names to drop from it (class prefix, course title, slug)
 * @returns {{number: number|null, date: string|null, topic: string}}
 */
export function parseName(name, courseNames = []) {
    let s = latinDigits(name.normalize('NFC')).replace(/\.(mp3|m4a|aac|ogg|oga|opus|wav|webm|flac)$/i, '')
        .replace(/_+/g, ' ').replace(/\s*\(\d+\)\s*$/, '');   // "(1)" = a second download of the same file

    const found = takeDate(s);
    s = found.rest.replace(/\bWA\d+\b/i, ' ');

    // A name the phone made up: its number counts recordings, not classes.
    const generic = /\b(whatsapp|ptt|aud|voice|recording|record|rec|memo|untitled)\b/i;
    const madeUp = generic.test(s);
    s = s.replace(new RegExp(generic.source, 'gi'), ' ').replace(/\b(audio|video|new)\b/gi, ' ');

    for (const site of SITE) s = s.replace(new RegExp(escape(site), 'giu'), ' ');
    s = tidy(s);
    for (const c of [...new Set(courseNames.filter(Boolean).map((n) => latinDigits(n.normalize('NFC'))))].sort((a, b) => b.length - a.length)) {
        const cut = s.replace(new RegExp(`^${escape(c)}(?![\\p{L}\\p{M}])`, 'iu'), '');
        if (cut !== s) { s = cut; break; }
    }

    let number = null;
    for (const re of [
        /(?:\b(?:class|lesson|part|episode|ep|no)\b|ক্লাস|পর্ব|দারস|দরস|পাঠ|নং|#)[\s\-–—:.#]*(\d{1,3})(?![\d\p{L}\p{M}])/iu,
        /^[\s\-–—:.#]*(\d{1,3})(?![\d\p{L}\p{M}])/u,
        /(?<=[\s\-–—])(\d{1,3})\s*$/u,
    ]) {
        const m = s.match(re);
        if (m && +m[1] > 0) {
            if (!madeUp) number = +m[1];
            s = s.slice(0, m.index) + ' ' + s.slice(m.index + m[0].length);
            break;
        }
    }

    let topic = tidy(s);
    if (/\p{Script=Bengali}/u.test(topic)) topic = bengaliDigits(topic);
    return { number, date: found.date, topic };
}

/** "সীরাত" + 26 + "হিজরত" → "সীরাত-২৬: হিজরত" (class titles are always Bengali content) */
export const classTitle = (prefix, number, topic) =>
    `${prefix}-${bengaliDigits(String(number).padStart(2, '0'))}${topic ? `: ${topic}` : ''}`.slice(0, 200);
