// Al-Quran reader and surah list (resources/views/quran/*). Everything streams from Al Quran Cloud
// (api.alquran.cloud, free, no key, CORS open) straight into the browser — the site stores and proxies
// nothing. Preferences are kept in the reader's own browser (localStorage), like the lesson audio player.
import { JUZS, PAGES, SURAHS } from './quran-meta';

const API = 'https://api.alquran.cloud/v1';
// IndoPak script: Al Quran Cloud has none, so it comes from the public-domain fawazahmed0/quran-api on jsDelivr
// (a copy of the King Fahd Complex Nastaleeq text). Also streamed to the browser only.
const INDOPAK = (n) => `https://cdn.jsdelivr.net/gh/fawazahmed0/quran-api@1/editions/ara-quranindopak/${n}.json`;
export const SCRIPTS = ['uthmani', 'indopak', 'tajweed'];
// Word by word (owner 2026-12-25) — Quran.com's data. With the super admin's Quran Foundation keys our server fetches it
// (quran.words, nothing stored); without them, or if that fails, the browser asks the old open api.quran.com, which
// Quran Foundation marked deprecated on 2026-12-01. Owner: once they switch it off, remove LEGACY_WORDS and its fallback.
const LEGACY_WORDS = (n, lang) => `https://api.quran.com/api/v4/verses/by_chapter/${n}?words=true&language=${lang}&word_fields=text_uthmani,text_indopak,text_uthmani_tajweed&fields=verse_key&per_page=300`;
const WORD_AUDIO = (s, a, w) => `https://audio.qurancdn.com/wbw/${String(s).padStart(3, '0')}_${String(a).padStart(3, '0')}_${String(w).padStart(3, '0')}.mp3`;
// Quran.com's tajweed rule names → the Al Quran Cloud letters our .tj-* colours use.
const QC_TJ = {
    ham_wasl: 'h', slnt: 's', laam_shamsiyah: 'l', madda_normal: 'n', madda_permissible: 'p', madda_necessary: 'm',
    madda_obligatory: 'o', madda_obligatory_monfasel: 'o', madda_obligatory_mottasel: 'o', qalaqah: 'q', ghunnah: 'g',
    ikhafa: 'f', ikhfa: 'f', ikhafa_shafawi: 'c', ikhfa_shafawi: 'c', iqlab: 'i', idgham_ghunnah: 'a', idgham_wo_ghunnah: 'u',
    idgham_shafawi: 'w', idgham_mutajanisayn: 'd', idgham_mutaqaribayn: 'b',
};
const PREFS_KEY = 'quran:prefs';
const LAST_KEY = 'quran:last';   // where this browser stopped reading — {s, a, at}; this browser only

import { nextStep } from './draw-steps.js';
import { drawVerseCard, canvasBlob } from './quran-card.js';

/** Latin surah slugs (quran.com spelling) for downloaded file names: surah-al-fatihah-1-3.png (owner 2026-12-08). */
const SURAH_SLUGS = 'al-fatihah al-baqarah ali-imran an-nisa al-maidah al-anam al-araf al-anfal at-tawbah yunus hud yusuf ar-rad ibrahim al-hijr an-nahl al-isra al-kahf maryam taha al-anbya al-hajj al-muminun an-nur al-furqan ash-shuara an-naml al-qasas al-ankabut ar-rum luqman as-sajdah al-ahzab saba fatir ya-sin as-saffat sad az-zumar ghafir fussilat ash-shuraa az-zukhruf ad-dukhan al-jathiyah al-ahqaf muhammad al-fath al-hujurat qaf adh-dhariyat at-tur an-najm al-qamar ar-rahman al-waqiah al-hadid al-mujadila al-hashr al-mumtahanah as-saf al-jumuah al-munafiqun at-taghabun at-talaq at-tahrim al-mulk al-qalam al-haqqah al-maarij nuh al-jinn al-muzzammil al-muddaththir al-qiyamah al-insan al-mursalat an-naba an-naziat abasa at-takwir al-infitar al-mutaffifin al-inshiqaq al-buruj at-tariq al-ala al-ghashiyah al-fajr al-balad ash-shams al-layl ad-duhaa ash-sharh at-tin al-alaq al-qadr al-bayyinah az-zalzalah al-adiyat al-qariah at-takathur al-asr al-humazah al-fil quraysh al-maun al-kawthar al-kafirun an-nasr al-masad al-ikhlas al-falaq an-nas'.split(' ');

export const TRANSLATIONS = [
    { id: 'bn.bengali', bn: 'মুহিউদ্দীন খান', en: 'Muhiuddin Khan (Bengali)' },
    { id: 'bn.hoque', bn: 'জহুরুল হক', en: 'Zohurul Hoque (Bengali)' },
    { id: 'en.sahih', bn: 'সহীহ ইন্টারন্যাশনাল (ইংরেজি)', en: 'Saheeh International (English)' },
];

// Verse-by-verse recitations (each ayah its own file, so a verse can be played, repeated and highlighted).
export const RECITERS = [
    { id: 'ar.alafasy', bn: 'মিশারী রাশিদ আল-আফাসী', en: 'Mishary Rashid Alafasy' },
    { id: 'ar.abdurrahmaansudais', bn: 'আব্দুর রহমান আস-সুদাইস', en: 'Abdurrahmaan As-Sudais' },
    { id: 'ar.saoodshuraym', bn: 'সাউদ আশ-শুরাইম', en: 'Saood ash-Shuraym' },
    { id: 'ar.mahermuaiqly', bn: 'মাহের আল-মুয়াইকিলি', en: 'Maher Al Muaiqly' },
    { id: 'ar.abdulbasitmurattal', bn: 'আব্দুল বাসিত (মুরাত্তাল)', en: 'Abdul Basit (Murattal)' },
    { id: 'ar.husary', bn: 'মাহমুদ খলীল আল-হুসারী', en: 'Mahmoud Khalil Al-Husary' },
    { id: 'ar.husarymujawwad', bn: 'আল-হুসারী (মুজাওয়াদ)', en: 'Al-Husary (Mujawwad)' },
    { id: 'ar.minshawi', bn: 'মুহাম্মাদ সিদ্দীক আল-মিনশাবী', en: 'Muhammad Siddiq Al-Minshawi' },
    { id: 'ar.minshawimujawwad', bn: 'আল-মিনশাবী (মুজাওয়াদ)', en: 'Al-Minshawi (Mujawwad)' },
    { id: 'ar.hudhaify', bn: 'আলী আল-হুযাইফী', en: 'Ali Al-Hudhaify' },
    { id: 'ar.ahmedajamy', bn: 'আহমাদ আল-আজমী', en: 'Ahmed al-Ajamy' },
    { id: 'ar.shaatree', bn: 'আবু বকর আশ-শাতরী', en: 'Abu Bakr Ash-Shaatree' },
    { id: 'ar.muhammadayyoub', bn: 'মুহাম্মাদ আইয়ুব', en: 'Muhammad Ayyoub' },
    { id: 'ar.muhammadjibreel', bn: 'মুহাম্মাদ জিবরীল', en: 'Muhammad Jibreel' },
    { id: 'ar.abdullahbasfar', bn: 'আব্দুল্লাহ বাসফার', en: 'Abdullah Basfar' },
    { id: 'ar.hanirifai', bn: 'হানী আর-রিফাঈ', en: 'Hani Ar-Rifai' },
    { id: 'ar.ibrahimakhbar', bn: 'ইবরাহীম আল-আখদার', en: 'Ibrahim Al-Akhdar' },
];

export const TAJWEED = ['n', 'p', 'o', 'm', 'q', 'g', 'f', 'c', 'i', 'a', 'u', 'w', 'd', 'h'];

const DEFAULTS = {
    mode: 'translation',          // 'translation' (verse by verse) | 'reading' (continuous, like a printed page)
    verseShow: 'both',            // verse by verse: 'both' | 'arabic' | 'translation'
    readShow: 'arabic',           // reading: 'arabic' | 'translation'
    script: 'tajweed',            // 'uthmani' | 'indopak' | 'tajweed' (colour-coded)
    arabicSize: 4,                // 1..8
    translationSize: 3,           // 1..6
    translations: ['bn.bengali'],
    reciter: 'ar.alafasy',
    speed: 1,
    repeat: false,
    autoscroll: true,
    wbw: false,                   // word by word under the Arabic (verse by verse view)
    wbwTranslit: false,           // …with each word's transliteration
    wbwLang: 'bn',                // the words' meaning: 'bn' | 'en'
};

const FIRST_AYAHS = 10;   // drawn at once: more than any screen shows

const isBn = () => (document.documentElement.lang || 'bn').startsWith('bn');
export const bnNum = (n) => (isBn() ? String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(n));
const arNum = (n) => String(n).replace(/\d/g, (d) => '٠١٢٣٤٥٦٧٨٩'[d]);
const label = (item) => (item ? (isBn() ? item.bn : item.en) : '');
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** Al Quran Cloud's tajweed markup — "[h:12[ٱ]" / "[n[ـٰ]" — into coloured spans (or plain text). */
// Rules can nest ("[o[ُوٓ[s[اْ]]" in 2:282), so the innermost tag is resolved first, repeatedly, until none is left.
function untag(text, fn) {
    let prev;
    do {
        prev = text;
        text = text.replace(/\[([a-z])(?::\d+)?\[([^[\]]*)\]/g, fn);
    } while (text !== prev);
    return text;
}
function tajweedHtml(text, colour) {
    const safe = esc(text.replace(/^﻿/, ''));
    return untag(safe, (_, code, inner) => (colour ? `<span class="tj tj-${code}">${inner}</span>` : inner));
}
/** The verse-end medallion (owner's design): gold frame, deep green inside, the number in Arabic digits. */
// The verse-marker design the super admin chose (ডিজাইন ও রং → আয়াত চিহ্ন); the reader sets it from its config.
let MARK = 'classic';
export function medal(n) {
    const digits = arNum(n);
    const three = digits.length > 2 ? ' is-3' : '';
    if (MARK !== 'classic') {
        // A drawn design from quran/_marks — same markup as quran/_mark.blade.php.
        return `<span class="ayah-mark am-svg am-${MARK}${three}" aria-label="${n}"><svg aria-hidden="true"><use href="#am-${MARK}" width="100%" height="100%"/></svg><b><s>${digits}</s></b></span>`;
    }
    // The Amiri Quran end-of-ayah ornament (U+06DD) drawn in gold over a green oval, the number on top in cream.
    return `<span class="ayah-mark${three}" aria-label="${n}"><i></i><span class="am-o" aria-hidden="true">۝</span><b><s>${digits}</s></b></span>`;
}
const plainText = (text) => untag(text.replace(/^﻿/, ''), (_, code, inner) => inner);

/**
 * Quran.com's verses → [{k: '2:255', w: [{u, i, j, m, t}]}]: each WORD's Uthmani, IndoPak and tajweed text, meaning and
 * transliteration; the verse-end sign is left out (the reader draws its own). QuranWordsService::compact() builds the same
 * shape on the server — change both together.
 */
export function compactWords(verses) {
    return (verses || []).map((v) => ({
        k: String(v.verse_key || ''),
        w: (v.words || []).filter((w) => w.char_type_name === 'word').map((w) => ({
            u: w.text_uthmani || '', i: w.text_indopak || '', j: w.text_uthmani_tajweed || '',
            m: w.translation?.text || '', t: w.transliteration?.text || '',
        })),
    }));
}
/** Quran.com's tajweed markup (<rule class=ghunnah>…</rule>) → escaped text with our .tj-* spans; any other tag dropped. */
export function wordTajweedHtml(src, colour = true) {
    let out = '';
    const open = [];
    for (const [piece, rule] of String(src).matchAll(/<rule class=["']?([\w-]+)["']?>|<\/rule>|<[^>]*>|[^<]+/g)) {
        if (rule !== undefined) {
            const code = colour ? QC_TJ[rule] : null;
            open.push(!!code);
            if (code) out += `<span class="tj tj-${code}">`;
        } else if (piece === '</rule>') {
            if (open.pop()) out += '</span>';
        } else if (!piece.startsWith('<')) {
            out += esc(piece);
        }
    }
    while (open.length) if (open.pop()) out += '</span>';
    return out;
}

async function getJson(url, raw = false) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const json = await res.json();
    if (raw) return json;
    if (json.code !== 200) throw new Error(json.status || 'API error');
    return json.data;
}

/** The 114 surahs' metadata — fixed data shipped with the site (quran-meta.js), so no API call and no wait. */
export async function surahMeta() {
    try { localStorage.removeItem('quran:meta:v2'); } catch { /* the old one-week browser copy is no longer needed */ }
    return { surahs: SURAHS, juzs: JUZS, pages: PAGES };
}

function loadPrefs() {
    try {
        const saved = JSON.parse(localStorage.getItem(PREFS_KEY) || '{}');
        const p = { ...DEFAULTS, ...saved };
        if (!saved.script && saved.tajweed === false) p.script = 'uthmani';   // earlier on/off switch
        delete p.tajweed;
        if (!SCRIPTS.includes(p.script)) p.script = DEFAULTS.script;
        if (!['both', 'arabic', 'translation'].includes(p.verseShow)) p.verseShow = 'both';
        p.mode = 'translation';   // owner 2026-12-07: a surah always opens verse by verse
        if (!['arabic', 'translation'].includes(p.readShow)) p.readShow = 'arabic';
        p.translations = (p.translations || []).filter((t) => TRANSLATIONS.some((x) => x.id === t));
        if (!RECITERS.some((r) => r.id === p.reciter)) p.reciter = DEFAULTS.reciter;
        if (!['bn', 'en'].includes(p.wbwLang)) p.wbwLang = 'bn';
        return p;
    } catch {
        return { ...DEFAULTS };
    }
}

export function lastRead() {
    try {
        const v = JSON.parse(localStorage.getItem(LAST_KEY) || 'null');
        return v && v.s >= 1 && v.s <= 114 && v.a >= 1 ? v : null;
    } catch {
        return null;
    }
}

/* ------------------------------------------------------------------ usage (time spent) */

/**
 * Counts how long this visitor reads (page visible) and listens (audio playing), and reports the deltas to
 * /quran/usage every 30 s and when leaving (sendBeacon). Only counters reach the server; the visitor id is a random
 * value this browser made for itself. `isPlaying` tells whether the recitation is playing right now.
 */
export function trackUsage(cfg, surah, isPlaying = () => false) {
    if (!cfg.usageUrl) return;
    let vid;
    try {
        vid = localStorage.getItem('quran:vid');
        if (!/^[a-f0-9]{32}$/.test(vid || '')) {
            vid = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
            localStorage.setItem('quran:vid', vid);
        }
    } catch {
        return;   // no storage → no stable id → do not count
    }
    let read = 0;
    let listen = 0;
    setInterval(() => {
        if (document.visibilityState === 'visible') read += 1;
        if (isPlaying()) listen += 1;
    }, 1000);
    const send = (beacon) => {
        if (read === 0 && listen === 0) return;
        const body = new FormData();
        body.append('_token', document.querySelector('meta[name="csrf-token"]')?.content ?? '');
        body.append('v', vid);
        body.append('s', String(surah || 0));
        body.append('r', String(Math.min(read, 90)));
        body.append('l', String(Math.min(listen, 90)));
        read = 0;
        listen = 0;
        if (beacon && navigator.sendBeacon) navigator.sendBeacon(cfg.usageUrl, body);
        else fetch(cfg.usageUrl, { method: 'POST', body, keepalive: true, credentials: 'same-origin' }).catch(() => {});
    };
    setInterval(() => send(false), 30000);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') send(true); });
    window.addEventListener('pagehide', () => send(true));
}

/* ------------------------------------------------------------------ surah list (index) */

export function quranIndex(cfg) {
    return {
        names: cfg.names,
        tab: 'surah',
        q: '',
        surahs: SURAHS,
        juzs: JUZS,
        last: lastRead(),
        bnNum,
        init() {
            trackUsage(cfg, 0);
        },
        name(s) { return isBn() ? this.names[s.n] : s.en; },
        /** The surah name's meaning in the interface language (Bengali list from the server, English from the API). */
        meaning(s) { return s ? (isBn() ? (cfg.meanings?.[s.n] ?? s.meaning) : s.meaning) : ''; },
        /** Does surah n fit the search box? (The cards themselves are written by the server.) */
        matches(n) {
            const q = this.q.trim().toLowerCase();
            if (!q) return true;
            const s = this.surahs[n - 1];
            const digits = q.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            return String(n) === digits || this.names[n].includes(this.q.trim())
                || s.en.toLowerCase().replace(/[^a-z]/g, '').includes(q.replace(/[^a-z]/g, '') || '\u0000') || s.ar.includes(this.q.trim());
        },
        noMatch() { return !this.surahs.some((s) => this.matches(s.n)); },
        url(n, ayah = null) { return cfg.url.replace('__N__', n) + (ayah && ayah > 1 ? `/${ayah}` : ''); },
        juzStart(j) {
            const s = this.surahs[j.surah - 1];
            return s ? { name: this.name(s), ayah: j.ayah } : null;
        },
    };
}

/* ------------------------------------------------------------------ reader */

export function quranReader(cfg) {
    return {
        // Signed-in reader's bookmarks + hifz (null for guests / feature off) — owner 2026-12-08
        me: cfg.me || null,
        bookmarks: new Set((cfg.me && cfg.me.bookmarks) || []),
        // Memorised verses of this surah, each on its own (owner 2026-12-11)
        hifz: new Set((cfg.me && cfg.me.memorized) || []),
        onlyHifz: false,     // show only the memorised verses
        revise: false,       // revision: Arabic + meaning hidden until the reader taps the verse
        revealed: new Set(),
        n: cfg.surah,
        names: cfg.names,
        t: cfg.t,
        prefs: loadPrefs(),
        TRANSLATIONS,
        RECITERS,
        TAJWEED,
        SCRIPTS,
        bnNum,
        arNum,
        surahs: [],
        surah: SURAHS[cfg.surah - 1] ?? null,   // bundled names, so the heading does not move when the text arrives
        ayahs: [],
        blocks: [],          // the verses drawn so far in the verse-by-verse view, a few per block (see drawAll)
        shown: 0,            // how many that is
        _drawT: null,
        _waiting: null,      // a verse asked for before it was drawn: { n, go }
        loading: true,
        failed: false,
        listOpen: false,
        listDrawn: window.matchMedia('(min-width: 1024px)').matches,   // on phones the sidebar's rows are made when it is first opened
        // sidebar: 'surah' | 'verse' | 'juz' | 'page' — kept for this browsing session, so jumping to a page in another
        // surah lands with the পৃষ্ঠা tab still open (owner 2026-12-07)
        listTab: (() => {
            // 'সূরা' by default; only a jump made FROM the sidebar (goTo) hands its tab to the next page, once.
            try {
                const t = sessionStorage.getItem('quran:listTab');
                sessionStorage.removeItem('quran:listTab');
                return ['surah', 'verse', 'juz', 'page'].includes(t) ? t : 'surah';
            } catch {
                return 'surah';
            }
        })(),
        pickSurah: cfg.surah,  // verse tab: whose verses are listed
        verseQ: '',
        juzs: [],
        pageStarts: [],      // page tab: where each mushaf page starts
        pageQ: '',
        settingsOpen: false,
        legendOpen: false,
        q: '',
        visible: { juz: null, page: null },
        // player
        audio: null,
        playing: false,
        current: null,       // index into ayahs
        playerShown: false,
        progress: 0,
        audioError: '',
        loadingAudio: false,
        copiedKey: null,
        hifzNote: '', hifzTimer: null,
        shareAyah: null,      // the verse in the share dialog
        shareFormat: 'square',
        shareImg: '',         // object URL of the preview image
        shareBusy: false,
        shareFlash: '',
        // word by word (owner 2026-12-25): null = not loaded; else one list of words per verse, in order
        wordsOn: !!cfg.words,
        words: null,
        wordsLang: null,
        wordsLoading: false,
        wordsFailed: false,
        wordAudio: null,
        sayingWord: null,     // 'ayah:word' while a word's recitation plays

        async init() {
            MARK = cfg.mark || 'classic';
            trackUsage(cfg, cfg.surah, () => this.playing);
            this.$watch('prefs', () => {
                try { localStorage.setItem(PREFS_KEY, JSON.stringify(this.prefs)); } catch { /* ignore */ }
            }, { deep: true });
            this.audio = new Audio();
            this.audio.preload = 'auto';
            this.audio.addEventListener('timeupdate', () => {
                this.progress = this.audio.duration ? (this.audio.currentTime / this.audio.duration) * 100 : 0;
            });
            this.audio.addEventListener('play', () => { this.playing = true; window.track('quran_play', { surah: cfg.surah }, { once: true }); });
            this.audio.addEventListener('pause', () => { this.playing = false; this.setLoading(false); });
            this.audio.addEventListener('waiting', () => this.setLoading(true));   // buffering: the file is still coming
            this.audio.addEventListener('playing', () => this.setLoading(false));
            this.audio.addEventListener('canplay', () => this.setLoading(false));
            this.audio.addEventListener('ended', () => this.onEnded());
            this.audio.addEventListener('error', () => this.onAudioError());

            this.$watch('listOpen', (open) => {
                if (!open || this.listDrawn) return;
                this.listDrawn = true;
                this.$nextTick(() => this.scrollListToCurrent());
            });
            window.matchMedia('(min-width: 1024px)').addEventListener('change', (e) => { if (e.matches) this.listDrawn = true; });
            this.startRevisionFromLink();
            if (this.wordsOn && this.prefs.wbw) this.loadWords();
            surahMeta().then((m) => { this.surahs = m.surahs; this.juzs = m.juzs; this.pageStarts = m.pages || []; this.$nextTick(() => this.scrollListToCurrent()); }).catch(() => {});
            await this.load();
        },

        async load() {
            this.loading = true;
            this.failed = false;
            try {
                const editions = ['quran-tajweed', ...this.prefs.translations, this.prefs.reciter];
                const data = await getJson(`${API}/surah/${this.n}/editions/${editions.join(',')}`);
                const [text, ...rest] = data;
                const audio = rest.pop();
                this.surah = { n: text.number, ar: text.name, en: text.englishName, meaning: text.englishNameTranslation, ayahs: text.numberOfAyahs, type: text.revelationType };
                this.ayahs = text.ayahs.map((a, i) => ({
                    n: a.numberInSurah,
                    global: a.number,
                    juz: a.juz,
                    page: a.page,
                    sajda: !!a.sajda,
                    raw: a.text,
                    plain: plainText(a.text),
                    tr: Object.fromEntries(rest.map((ed) => [ed.edition.identifier, ed.ayahs[i]?.text ?? ''])),
                    audio: audio.ayahs[i]?.audio,
                    audio2: audio.ayahs[i]?.audioSecondary?.[0],
                }));
                this.visible = { juz: this.ayahs[0]?.juz, page: this.ayahs[0]?.page };
                if (this.prefs.script === 'indopak') await this.loadIndopak();
                this.blocks = [];
                this.shown = 0;
                this.addBlock(FIRST_AYAHS);
                this.loading = false;
                this.$nextTick(() => { this.observe(); this.drawAll(); this.jumpToStart(); setTimeout(() => this.scrollListToCurrent(), 450); });
            } catch {
                this.failed = true;
                this.loading = false;
            }
        },

        /* --- drawing a long surah in steps --- */
        // All 286 verses of Al-Baqarah at once froze a phone for over a second. The first verses are drawn at once, the
        // rest a few at a time with a pause between, so the page answers taps meanwhile; the whole surah is there within a
        // few seconds (find-in-page and printing need it). A step's size follows how long the last one took on this device.
        // Each step is a block of its own, so drawing more never touches the verses already there. Reading mode, which a
        // surah never opens in, still draws everything at once.
        addBlock(size) {
            const to = Math.min(this.ayahs.length, this.shown + size);
            this.blocks.push({ from: this.shown, items: this.ayahs.slice(this.shown, to).map((a, k) => ({ a, i: this.shown + k })) });
            this.shown = to;
        },
        get allDrawn() { return this.shown >= this.ayahs.length; },
        drawAll() {
            clearTimeout(this._drawT);
            let size = 4;
            const step = () => {
                if (this.allDrawn) return;
                const from = this.shown;
                const t = performance.now();
                this.addBlock(size);
                this.$nextTick(() => {
                    this.observe(from);
                    size = nextStep(size, performance.now() - t, this._waiting ? 40 : 12);
                    // Someone waiting to reach a verse further down: no pause.
                    this._drawT = setTimeout(step, this._waiting ? 0 : 10);
                    if (this._waiting && this.shown >= this._waiting.n) { const w = this._waiting; this._waiting = null; w.go(); }
                });
            };
            this._drawT = setTimeout(step, 30);
        },

        async loadIndopak() {
            if (!this.ayahs.length || this.ayahs[0].indopak !== undefined) return;
            try {
                const rows = (await getJson(INDOPAK(this.n), true)).chapter || [];
                const dirMarks = new RegExp(`[${String.fromCharCode(8206, 8207)}]`, 'g');   // LRM / RLM
                this.ayahs.forEach((a, i) => { a.indopak = String(rows[i]?.text || '').replace(dirMarks, '').trim(); });
            } catch {
                this.prefs.script = 'uthmani';
            }
        },
        async setScript(sc) {
            if (sc === 'indopak') await this.loadIndopak();
            this.prefs.script = sc;
        },

        /* --- word by word (owner 2026-12-25) --- */
        async loadWords() {
            const lang = this.prefs.wbwLang;
            if (!this.wordsOn || this.wordsLoading || (this.words && this.wordsLang === lang)) return;
            this.wordsLoading = true;
            this.wordsFailed = false;
            let verses = null;
            if (cfg.words.url) {   // the official API, through our server
                try {
                    const res = await fetch(`${cfg.words.url.replace('__N__', this.n)}?lang=${lang}`, { headers: { Accept: 'application/json' } });
                    if (res.ok) verses = (await res.json()).verses;
                } catch { /* fall back below */ }
            }
            if (!verses) {         // the old open api.quran.com
                try {
                    verses = compactWords((await getJson(LEGACY_WORDS(this.n, lang), true)).verses);
                } catch { /* failed */ }
            }
            this.wordsLoading = false;
            if (!verses || !verses.length) { this.wordsFailed = true; return; }
            this.words = verses.map((v) => v.w);
            this.wordsLang = lang;
        },
        setWbw(on) {
            this.prefs.wbw = on;
            if (on) { this.prefs.mode = 'translation'; if (this.prefs.verseShow === 'translation') this.prefs.verseShow = 'both'; this.loadWords(); }
            this.$nextTick(() => this.observe());
        },
        setWbwLang(lang) {
            this.prefs.wbwLang = lang;
            if (this.prefs.wbw) this.loadWords();
        },
        /** Word by word is drawn for this verse: switched on, verse-by-verse view with Arabic, and the words have arrived. */
        wbwFor(i) {
            return this.wordsOn && this.prefs.wbw && this.prefs.mode === 'translation' && this.prefs.verseShow !== 'translation'
                && !!this.words && !!this.words[i] && this.words[i].length > 0;
        },
        wordsOf(i) { return (this.words && this.words[i]) || []; },
        wordArabic(w) {
            if (this.prefs.script === 'indopak' && w.i) return esc(w.i.replace(/[\u200e\u200f]/g, ''));
            if (w.j) return wordTajweedHtml(w.j, this.prefs.script === 'tajweed');
            return esc(w.u);
        },
        sayWord(a, wi) {
            if (!this.wordAudio) {
                this.wordAudio = new Audio();
                this.wordAudio.addEventListener('ended', () => { this.sayingWord = null; });
                this.wordAudio.addEventListener('error', () => { this.sayingWord = null; });
            }
            if (this.playing) this.audio.pause();
            this.sayingWord = `${a.n}:${wi + 1}`;
            this.wordAudio.src = WORD_AUDIO(this.n, a.n, wi + 1);
            this.wordAudio.play().catch(() => { this.sayingWord = null; });
        },

        async reloadTranslations() {
            if (!this.prefs.translations.length) return;
            try {
                const data = await getJson(`${API}/surah/${this.n}/editions/${this.prefs.translations.join(',')}`);
                const eds = Array.isArray(data) ? data : [data];
                this.ayahs.forEach((a, i) => { a.tr = Object.fromEntries(eds.map((ed) => [ed.edition.identifier, ed.ayahs[i]?.text ?? ''])); });
            } catch { /* keep what is shown */ }
        },

        async changeReciter() {
            const wasPlaying = this.playing;
            this.audio.pause();
            try {
                const ed = await getJson(`${API}/surah/${this.n}/${this.prefs.reciter}`);
                this.ayahs.forEach((a, i) => { a.audio = ed.ayahs[i]?.audio; a.audio2 = ed.ayahs[i]?.audioSecondary?.[0]; });
                if (this.current !== null && wasPlaying) this.playAt(this.current);
            } catch {
                this.audioError = this.t.audio_failed;
            }
        },

        toggleTranslation(id) {
            const list = this.prefs.translations;
            this.prefs.translations = list.includes(id) ? list.filter((x) => x !== id) : TRANSLATIONS.map((x) => x.id).filter((x) => x === id || list.includes(x));
            this.reloadTranslations();
        },

        resetPrefs() {
            const reciterChanged = this.prefs.reciter !== DEFAULTS.reciter;
            this.prefs = { ...DEFAULTS, translations: [...DEFAULTS.translations] };
            this.reloadTranslations();
            if (reciterChanged) this.changeReciter();
        },

        /* --- rendering helpers --- */
        arabic(a) {
            if (this.prefs.script === 'indopak' && a.indopak) return esc(a.indopak);
            return tajweedHtml(a.raw, this.prefs.script === 'tajweed');
        },
        get scriptClass() { return this.prefs.script === 'indopak' ? 'quran-indopak' : ''; },
        marker(a) { return medal(a.n); },
        get tajweedOn() { return this.prefs.script === 'tajweed'; },
        set tajweedOn(v) { this.setScript(v ? 'tajweed' : 'uthmani'); },
        sizeStep(key, d, max) { this.prefs[key] = Math.min(max, Math.max(1, this.prefs[key] + d)); },
        surahName(s) { return s ? (isBn() ? this.names[s.n] : s.en) : ''; },
        trLabel(id) { return label(TRANSLATIONS.find((x) => x.id === id)); },
        reciterLabel() { return label(RECITERS.find((x) => x.id === this.prefs.reciter)); },
        get arabicPx() {
            const px = [22, 26, 30, 34, 38, 44, 50, 58][this.prefs.arabicSize - 1] || 34;
            return window.innerWidth < 640 ? Math.round(px * 0.82) : px;   // phones: same steps, a little smaller
        },
        get trPx() { return [14, 15, 16, 18, 20, 22][this.prefs.translationSize - 1] || 16; },
        get showBismillah() { return this.n !== 1 && this.n !== 9; },
        filteredSurahs() {
            const q = this.q.trim().toLowerCase();
            if (!q) return this.surahs;
            const digits = q.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            return this.surahs.filter((s) => String(s.n) === digits || this.names[s.n].includes(this.q.trim()) || s.en.toLowerCase().includes(q));
        },
        url(n, ayah = null) { return cfg.url.replace('__N__', n) + (ayah && ayah > 1 ? `/${ayah}` : ''); },
        /** Settings preview: the bismillah in the chosen script, with the verse-end medallion. */
        get previewHtml() {
            const text = {
                indopak: 'بِسۡمِ اللّٰهِ الرَّحۡمٰنِ الرَّحِيۡمِ',
                uthmani: 'بِسْمِ ٱللَّهِ ٱلرَّحْمَـٰنِ ٱلرَّحِيمِ',
                tajweed: 'بِسْمِ <span class="tj tj-h">ٱ</span>للَّهِ <span class="tj tj-h">ٱ</span><span class="tj tj-h">ل</span>رَّحْمَ<span class="tj tj-n">ـٰ</span>نِ <span class="tj tj-h">ٱ</span><span class="tj tj-h">ل</span>رَّح<span class="tj tj-p">ِي</span>مِ',
            }[this.prefs.script];
            return `${text} ${medal(1)}`;
        },
        get sourceLine() {
            const line = this.t.source.replace(':translators', this.prefs.translations.map((id) => this.trLabel(id)).join(', ') || '—').replace(':reciter', this.reciterLabel());
            return this.wordsOn && this.prefs.wbw ? `${line} · ${this.t.wbw_source}` : line;
        },

        /* --- scrolling & position --- */
        jumpToStart() {
            const p = new URLSearchParams(location.search);
            // /quran/2/282 (short link), or the older ?startingVerse=282 / #282 links already shared
            const v = parseInt(cfg.startAyah || p.get('startingVerse') || location.hash.replace('#', '') || '0', 10);
            if (v > 1) this.scrollToAyah(v, 'instant');   // not 'auto': the site's CSS would glide through the whole surah
        },
        scrollToAyah(n, behavior = 'smooth') {
            this._waiting = null;
            if (n > this.shown && n <= this.ayahs.length && !document.getElementById(`ayah-${n}`)) {   // not drawn yet: go there as soon as it is
                this._waiting = { n, go: () => this.scrollToAyah(n, behavior) };
                return;
            }
            const el = document.getElementById(`ayah-${n}`);
            if (!el) return;
            const top = el.getBoundingClientRect().top + window.scrollY - 140;
            window.scrollTo({ top, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : behavior });
        },
        /** Centre the current surah / verse / juz / page row inside its own list — never scrolls the page itself. */
        scrollListToCurrent() {
            this.$root.querySelectorAll('[data-current-surah]').forEach((el) => {
                const list = el.closest('nav');
                if (!list || !el.offsetParent) return;   // hidden tab
                const delta = el.getBoundingClientRect().top - list.getBoundingClientRect().top;
                list.scrollTop += delta - list.clientHeight / 2 + el.offsetHeight / 2;
            });
        },
        /** Watch which verse is being read. `from` = only verses just added at the end (index), the rest is watched already. */
        observe(from = 0) {
            if (from && this._io) {
                this.$root.querySelectorAll('[data-ayah]').forEach((el) => { if (+el.dataset.i >= from) this._io.observe(el); });
                return;
            }
            this._io?.disconnect();
            this._io = new IntersectionObserver((entries) => {
                const top = entries.filter((e) => e.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (!top) return;
                const a = this.ayahs[+top.target.dataset.i];
                if (a) { this.visible = { juz: a.juz, page: a.page }; this.remember(a.n); }
            }, { rootMargin: '-141px 0px -55% 0px' });
            this.$root.querySelectorAll('[data-ayah]').forEach((el) => this._io.observe(el));
        },

        /** The surah's verses grouped by mushaf page (reading mode), in order. */
        get pages() {
            const out = [];
            this.ayahs.forEach((a, i) => {
                if (!out.length || out[out.length - 1].page !== a.page) out.push({ page: a.page, items: [] });
                out[out.length - 1].items.push({ a, i });
            });
            return out;
        },
        setMode(m) { this.prefs.mode = m; if (m === 'reading') { this.onlyHifz = false; this.revise = false; } this.$nextTick(() => this.observe()); },
        setVerseShow(v) { this.prefs.mode = 'translation'; this.prefs.verseShow = v; this.$nextTick(() => this.observe()); },
        setReadShow(v) { this.prefs.mode = 'reading'; this.onlyHifz = false; this.revise = false; this.prefs.readShow = v; this.$nextTick(() => this.observe()); },

        remember(ayah) {
            clearTimeout(this._rt);
            this._rt = setTimeout(() => {
                try { localStorage.setItem(LAST_KEY, JSON.stringify({ s: this.n, a: ayah, at: Date.now() })); } catch { /* ignore */ }
            }, 800);
        },

        /* --- sidebar: verse and juz jumps --- */
        pickedSurah() { return this.surahs[this.pickSurah - 1]; },
        verseList() {
            const total = this.pickedSurah()?.ayahs ?? 0;
            const q = this.verseQ.trim().replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            const all = Array.from({ length: total }, (_, i) => i + 1);
            return q ? all.filter((v) => String(v).startsWith(q)) : all;
        },
        /** Page tab: the pages to list, narrowed by the typed page number (Bengali or Latin digits). */
        pageList() {
            const q = this.pageQ.trim().replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
            const all = this.pageStarts.map((p, i) => ({ n: i + 1, ...p }));
            return q ? all.filter((p) => String(p.n).startsWith(q)) : all;
        },
        goTo(surah, ayah) {
            if (surah === this.n) {
                this.listOpen = false;
                this.scrollToAyah(ayah);
            } else {
                try { sessionStorage.setItem('quran:listTab', this.listTab); } catch { /* ignore */ }
                location.href = this.url(surah, ayah);
            }
        },

        /* --- player --- */
        playAt(i) {
            const a = this.ayahs[i];
            if (!a?.audio) return;
            this.current = i;
            this.playerShown = true;
            this.audioError = '';
            this.setLoading(true);
            this.audio.src = a.audio;
            this.audio.playbackRate = this.prefs.speed;
            this.audio.play().catch(() => this.setLoading(false));
            if (this.prefs.autoscroll) this.scrollToAyah(a.n);
            this.remember(a.n);
            const next = this.ayahs[i + 1];
            if (next?.audio) { const pre = new Audio(); pre.preload = 'auto'; pre.src = next.audio; }
        },
        /** Show the loading ring only when a wait lasts — each verse is its own file, and fetching the next one
         *  usually takes a fraction of a second, which should not flash anything. */
        setLoading(on) {
            clearTimeout(this._loadT);
            if (on) this._loadT = setTimeout(() => { this.loadingAudio = true; }, 350);
            else this.loadingAudio = false;
        },
        toggleAyah(i) {
            if (this.current === i && this.playing) this.audio.pause();
            else if (this.current === i && this.audio.src) this.audio.play();
            else this.playAt(i);
        },
        toggle() {
            if (this.current === null) return this.playAt(0);
            this.playing ? this.audio.pause() : this.audio.play().catch(() => {});
        },
        prev() { if (this.current > 0) this.playAt(this.current - 1); },
        next() { if (this.current !== null && this.current < this.ayahs.length - 1) this.playAt(this.current + 1); },
        onEnded() {
            if (this.prefs.repeat) { this.audio.currentTime = 0; this.audio.play(); return; }
            // With "only memorised" on, the recitation moves to the next memorised verse
            let next = this.current + 1;
            while (next < this.ayahs.length && !this.showAyah(this.ayahs[next])) next++;
            if (next < this.ayahs.length) this.playAt(next);
            else this.playing = false;
        },
        onAudioError() {
            const a = this.ayahs[this.current];
            if (a?.audio2 && this.audio.src !== a.audio2) { this.audio.src = a.audio2; this.audio.play().catch(() => {}); return; }
            this.setLoading(false);
            this.audioError = this.t.audio_failed;
        },
        cycleSpeed() {
            const speeds = [0.75, 1, 1.25, 1.5, 2];
            this.prefs.speed = speeds[(speeds.indexOf(this.prefs.speed) + 1) % speeds.length];
            this.audio.playbackRate = this.prefs.speed;
        },
        seek(e) {
            const r = e.currentTarget.getBoundingClientRect();
            const x = (document.dir === 'rtl' ? r.right - e.clientX : e.clientX - r.left) / r.width;
            if (this.audio.duration) this.audio.currentTime = Math.max(0, Math.min(1, x)) * this.audio.duration;
        },
        closePlayer() { this.audio.pause(); this.playerShown = false; this.current = null; },

        /* --- copy / share --- */
        verseLink(a) { return new URL(cfg.url.replace("__N__", this.n) + `/${a.n}`, location.href).href; },
        async copy(a) {
            const tr = this.prefs.translations.map((id) => a.tr[id]).filter(Boolean).join('\n');
            const ref = `— ${this.surahName(this.surah)} ${bnNum(this.n)}:${bnNum(a.n)}`;
            // The verse's own link under it (owner 2026-12-08), so a pasted verse leads back here.
            await navigator.clipboard?.writeText(`${a.plain}\n\n${tr}\n${ref}`.trim() + `\n${this.verseLink(a)}`);
            this.flashCopied(`c${a.n}`);
        },
        /* Share dialog (quran.com-style): link, social apps, and the verse as an image for social media. */
        share(a) {
            this.shareAyah = a;
            this.shareFlash = '';
            this.renderShareImage();
        },
        closeShare() {
            this.shareAyah = null;
            if (this.shareImg) URL.revokeObjectURL(this.shareImg);
            this.shareImg = '';
        },
        setShareFormat(f) { if (this.shareFormat !== f) { this.shareFormat = f; this.renderShareImage(); } },
        shareCardData(a) {
            const id = this.prefs.translations.find((t) => a.tr[t]);
            const ar = '٠١٢٣٤٥٦٧٨٩';
            return {
                arabic: `${a.plain}\u00A0\u06DD${String(a.n).replace(/\d/g, (x) => ar[x])}`,
                translation: id ? a.tr[id] : '',
                surah: this.surahName(this.surah),
                ref: `${bnNum(this.n)}:${bnNum(a.n)}`,
                link: this.verseLink(a).replace(/^https?:\/\//, ''),
                site: this.t.site_name,
                format: this.shareFormat,
            };
        },
        async renderShareImage() {
            const a = this.shareAyah;
            if (!a) return;
            this.shareBusy = true;
            try {
                const blob = await canvasBlob(await drawVerseCard(this.shareCardData(a)));
                if (this.shareAyah !== a) return;
                if (this.shareImg) URL.revokeObjectURL(this.shareImg);
                this.shareBlob = blob;
                this.shareImg = URL.createObjectURL(blob);
            } finally {
                this.shareBusy = false;
            }
        },
        shareFile() {
            const name = `surah-${SURAH_SLUGS[this.n - 1] || this.n}-${this.n}-${this.shareAyah.n}${this.shareFormat === 'story' ? '-story' : ''}.png`;
            return new File([this.shareBlob], name, { type: 'image/png' });
        },
        socialUrl(kind) {
            const a = this.shareAyah;
            if (!a) return '#';
            const link = encodeURIComponent(this.verseLink(a));
            const text = encodeURIComponent(`${this.surahName(this.surah)} ${bnNum(this.n)}:${bnNum(a.n)}`);
            return {
                facebook: `https://www.facebook.com/sharer/sharer.php?u=${link}`,
                x: `https://x.com/intent/post?url=${link}&text=${text}`,
                whatsapp: `https://wa.me/?text=${text}%20${link}`,
                telegram: `https://t.me/share/url?url=${link}&text=${text}`,
            }[kind];
        },
        flashShare(msg) { this.shareFlash = msg; setTimeout(() => { if (this.shareFlash === msg) this.shareFlash = ''; }, 1800); },
        shared(method) { window.track('share', { method, content_type: 'ayah', item_id: `${this.n}:${this.shareAyah?.n}` }); },
        async copyShareLink() {
            await navigator.clipboard?.writeText(this.verseLink(this.shareAyah));
            this.shared('copy_link');
            this.flashShare(this.t.link_copied);
        },
        downloadShareImage() {
            if (!this.shareBlob) return;
            const link = document.createElement('a');
            link.href = this.shareImg;
            link.download = this.shareFile().name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            this.shared('image');
        },
        get canCopyImage() { return !!(window.ClipboardItem && navigator.clipboard?.write); },
        async copyShareImage() {
            try {
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': this.shareBlob })]);
                this.shared('image');
                this.flashShare(this.t.image_copied);
            } catch { this.downloadShareImage(); }
        },
        get canNativeShare() { return !!navigator.share; },
        async nativeShare() {
            const a = this.shareAyah;
            const data = { title: `${this.surahName(this.surah)} ${bnNum(this.n)}:${bnNum(a.n)}`, url: this.verseLink(a) };
            const file = this.shareBlob && this.shareFile();
            try {
                if (file && navigator.canShare?.({ files: [file] })) await navigator.share({ files: [file], title: data.title, text: data.url });
                else await navigator.share(data);
                this.shared('native');
            } catch { /* cancelled */ }
        },
        /* --- bookmarks & hifz (signed-in) --- */
        isBookmarked(a) { return this.bookmarks.has(a.n); },
        async personal(url, body) {
            const r = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify(body),
            });
            return r.ok ? r.json() : null;
        },
        async toggleBookmark(a) {
            if (!this.me) return;
            const res = await this.personal(this.me.bookmarkUrl, { surah: this.n, ayah: a.n });
            if (!res) return;
            const next = new Set(this.bookmarks);
            res.bookmarked ? next.add(a.n) : next.delete(a.n);
            this.bookmarks = next;
        },
        /* hifz, one verse at a time (owner 2026-12-11) */
        isMemorized(a) { return this.hifz.has(a.n); },
        showAyah(a) { return !this.onlyHifz || this.hifz.has(a.n); },
        isHiddenForRevision(a) { return this.revise && !this.revealed.has(a.n); },
        hifzToast(msg) {
            this.hifzNote = msg;
            clearTimeout(this.hifzTimer);
            this.hifzTimer = setTimeout(() => { this.hifzNote = ''; }, 2800);
        },
        async toggleMemorized(a) {
            if (!this.me) return;
            const res = await this.personal(this.me.hifzUrl, { surah: this.n, ayah: a.n });
            if (!res) return;
            const next = new Set(this.hifz);
            res.memorized ? next.add(a.n) : next.delete(a.n);
            this.hifz = next;
            this.hifzToast((res.memorized ? this.t.hifz_marked : this.t.hifz_unmarked).replace(':n', bnNum(a.n)));
            if (!next.size) { this.onlyHifz = false; this.revise = false; }
        },
        async wholeSurah(all) {
            if (!this.me) return;
            if (!all && !window.confirm(this.t.hifz_clear_confirm)) return;
            const res = await this.personal(this.me.hifzSurahUrl, { surah: this.n, all });
            if (!res) return;
            this.hifz = new Set(res.ayahs);
            this.hifzToast(all ? this.t.hifz_all_marked : this.t.hifz_cleared);
            if (!all) { this.onlyHifz = false; this.revise = false; }
        },
        get allMemorized() { return this.me && this.hifz.size >= this.me.total; },
        get hifzPercent() { return this.me && this.me.total ? Math.round(this.hifz.size / this.me.total * 100) : 0; },
        setOnlyHifz(on) {
            this.onlyHifz = on;
            if (on) this.prefs.mode = 'translation';
            this.$nextTick(() => this.observe());
        },
        setRevise(on) {
            this.revise = on;
            this.revealed = new Set();
            if (on) this.prefs.mode = 'translation';
            this.$nextTick(() => this.observe());
        },
        reveal(a) {
            const next = new Set(this.revealed);
            next.has(a.n) ? next.delete(a.n) : next.add(a.n);
            this.revealed = next;
        },
        startRevisionFromLink() {
            // "/quran/112?revise=1" from My Quran: only the memorised verses, hidden until tapped
            if (!this.me || !this.hifz.size || new URLSearchParams(location.search).get('revise') !== '1') return;
            this.onlyHifz = true;
            this.revise = true;
            this.prefs.mode = 'translation';
        },

        flashCopied(key) { this.copiedKey = key; setTimeout(() => { if (this.copiedKey === key) this.copiedKey = null; }, 1600); },
    };
}
