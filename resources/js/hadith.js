// Hadith reader (resources/views/hadith/*). Like the Quran reader, every hadith streams from the public-domain
// fawazahmed0/hadith-api on jsDelivr straight into the browser — the site stores and proxies nothing. The reader's
// own display preferences live in their localStorage only.

const PREFS_KEY = 'hadith:prefs';
const isBn = () => document.documentElement.lang !== 'en';
const bnNum = (n) => (isBn() ? String(n).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(n));
const latinDigits = (s) => String(s).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
// NFC, no joiners, Bengali digits as Latin, lower-case Latin: so "২৫" finds "25" and the two spellings of য় match.
const norm = (s) => latinDigits(String(s).normalize('NFC').replace(/[‌‍]/g, '')).toLowerCase();
// Some Bengali rows start with a stray danda from the source.
const clean = (s) => String(s || '').replace(/^[\s।]+/, '').trim();

// jsDelivr refuses a file it has not cached yet with 403 "Package size exceeded the configured limit of 150 MB" (the
// hadith repository is bigger than its GitHub mirror allows), so a failed read is retried once from GitHub's own raw
// server — the same public file, open CORS (HadithMeta::MIRROR; both hosts are in the CSP's connect-src).
const JSDELIVR = 'https://cdn.jsdelivr.net/gh/fawazahmed0/hadith-api@1/';
const GITHUB_RAW = 'https://raw.githubusercontent.com/fawazahmed0/hadith-api/1/';

async function getJson(url) {
    const res = await fetch(url);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return res.json();
}

async function fetchJson(url) {
    try {
        return await getJson(url);
    } catch (e) {
        if (!url.startsWith(JSDELIVR)) throw e;
        return getJson(GITHUB_RAW + url.slice(JSDELIVR.length));
    }
}

// Bukhari and Muslim end most hadiths with a bracket giving the hadith's number in the Bengali printed editions —
// "(আধুনিক প্রকাশনীঃ ২, ইসলামিক ফাউন্ডেশনঃ)", "(ইসলামিক ফাউন্ডেশন ১০৪২, ইসলামিক সেন্টার)" — often with a publisher but no
// number. That bracket is taken out of the text and shown as labelled numbers; a publisher without a number is dropped.
const PUBLISHERS = [
    ['adhunik', /আধুনিক\s*প্রকাশনী/g],
    ['ifb', /ইসলাম(?:িক|ী)\s*ফাউন্ডেশন(?:\s*বাংলাদেশ)?/g],
    ['ic', /(?:বাংলাদেশ\s*)?ইসলাম(?:িক|ী|ীক)\s*সেন্টার/g],
    ['tawheed', /তাওহীদ\s*পাবলিকেশন(?:্স)?/g],
];
export function splitEditions(text) {
    const m = /\(([^()]*(?:প্রকাশনী|ফাউন্ডেশন|সেন্টার|পাবলিকেশন)[^()]*)\)\s*$/.exec(text);
    if (!m) return { text, editions: [] };
    const inner = m[1];
    const hits = [];
    for (const [key, re] of PUBLISHERS) {
        re.lastIndex = 0;
        let h;
        while ((h = re.exec(inner))) hits.push({ key, start: h.index, end: h.index + h[0].length });
    }
    hits.sort((a, b) => a.start - b.start);
    const editions = [];
    hits.forEach((h, i) => {
        const raw = inner.slice(h.end, hits[i + 1]?.start ?? inner.length)
            .replace(/[০-৯0-9]+\s*(?:ম|য়|র্থ|ষ্ঠ|তম)?\s*খণ্ড/g, ' ')      // a volume, not the hadith number
            .replace(/নাই|নেই/g, ' ');
        const num = raw.match(/[০-৯0-9]+(?:\s*শেষাংশ|\s*প্রথমাংশ|\s*মধ্যাংশ)?/);
        if (num) editions.push({ key: h.key, no: num[0].replace(/\s+/g, ' ').trim() });
    });
    return { text: text.slice(0, m.index).trim(), editions };
}

// The source's grades are English; the Bengali UI shows them in Bengali, word by word (unknown words stay as they are).
const GRADE_WORDS = {
    sahih: 'সহীহ', hasan: 'হাসান', daif: 'যঈফ', very: 'অত্যন্ত', mauquf: 'মাওকূফ', muquf: 'মাওকূফ', maqtu: 'মাকতূ',
    lighairihi: 'লিগাইরিহী', isnaad: 'সনদ', sanad: 'সনদ', mawdu: 'মাওযূ', munkar: 'মুনকার', shadh: 'শায', mursal: 'মুরসাল',
    agreed: 'মুত্তাফাকুন', upon: 'আলাইহ', bukhari: 'বুখারী', muslim: 'মুসলিম', and: 'ও', hadith: 'হাদীস', matn: 'মতন',
    mutawatir: 'মুতাওয়াতির', batil: 'বাতিল', malool: 'মা‘লূল', mukhtasar: 'সংক্ষিপ্ত', witness: 'শাহিদ', through: 'মাধ্যমে',
    after: 'পরে', last: 'শেষ',
};
const GRADERS = {
    'Al-Albani': 'আলবানী', 'Zubair Ali Zai': 'যুবাইর আলী যাঈ', 'Ahmad Muhammad Shakir': 'আহমাদ শাকির',
    'Shuaib Al Arnaut': 'শু‘আইব আল-আরনাঊত', 'Muhammad Muhyi Al-Din Abdul Hamid': 'মুহিউদ্দীন আব্দুল হামীদ',
    'Muhammad Fouad Abd al-Baqi': 'ফুয়াদ আব্দুল বাকী', 'Abu Ghuddah': 'আবু গুদ্দাহ', 'Bashar Awad Maarouf': 'বাশশার আওয়াদ মা‘রূফ',
    'Salim al-Hilali': 'সালিম আল-হিলালী',
};
export function gradeText(g) {
    if (!isBn()) return g;
    return g.replace(/[A-Za-z]+/g, (w) => GRADE_WORDS[w.toLowerCase()] ?? w).replace(/\s*-\s*/g, ' — ');
}
export const graderName = (n) => (isBn() ? GRADERS[n] ?? n : n);

/**
 * Split a grade into the grade itself and "where else it is narrated". Zubair Ali Zai (and a few others) often grade a
 * hadith by pointing at Bukhari / Muslim: "Sahih Bukhari (1023) Sahih Muslim (894)" means "sahih — it is also in
 * Sahih al-Bukhari no. 1023 and Sahih Muslim no. 894"; "Sahih - Agreed Upon" / "Bukhari And Muslim" means it is in
 * both (muttafaqun alayh). Returns { grade, also } with also = '' when there is no such pointer.
 */
export function gradeParts(g) {
    const refs = [];
    let rest = String(g).replace(/Sahih\s+(Bukhari|Muslim)(?:\s*\(([^)]*)\))?/gi, (_, book, nums) => {
        refs.push({ book: book.toLowerCase(), nums: (nums || '').trim() });
        return ' ';
    });
    let both = false;
    rest = rest.replace(/Agreed\s+Upon|Bukhari\s+And\s+Muslim/gi, () => { both = true; return ' '; });
    rest = rest.replace(/\s+/g, ' ').replace(/^[\s-]+|[\s-]+$/g, '').trim() || 'Sahih';
    const bn = isBn();
    const name = { bukhari: bn ? 'সহীহ বুখারী' : 'Sahih al-Bukhari', muslim: bn ? 'সহীহ মুসলিম' : 'Sahih Muslim' };
    // "894 After 893" = the narration printed right after no. 893 → "৮৯৪ (৮৯৩-এর পরে)"
    const nums = (t) => {
        const x = t.replace(/\s+/g, ' ').replace(/،/g, ',').replace(/(\d+) After (\d+)/gi, bn ? '$1 ($2-এর পরে)' : '$1 (after $2)')
            .replace(/Through Last (\d+)/gi, bn ? '$1 পর্যন্ত' : 'to $1');
        return bn ? gradeText(x).replace(/ — /g, '-').replace(/\d+/g, (d) => bnNum(d)) : x;
    };
    let also = '';
    if (refs.length) {
        const list = refs.map((r) => name[r.book] + (r.nums ? ` ${nums(r.nums)}` : ''));
        also = (bn ? 'আরও আছে: ' : 'Also in: ') + list.join(' · ');
    } else if (both) {
        also = bn ? 'বুখারী ও মুসলিম দুটোতেই আছে (মুত্তাফাকুন আলাইহি)' : 'in both Bukhari and Muslim (muttafaqun alayh)';
    }
    return { grade: gradeText(rest), tone: gradeTone(rest), also };
}
// sahih → green, hasan → blue, daif/weaker → amber (the label always says it in words too)
export const gradeTone = (g) => {
    const s = g.toLowerCase();
    if (/daif|mawdu|munkar|batil|shadh|malool/.test(s)) return 'weak';
    if (/hasan/.test(s) && !/sahih/.test(s)) return 'hasan';
    return /sahih/.test(s) ? 'sahih' : 'other';
};

function loadPrefs() {
    try {
        return { arabic: true, size: 3, ...JSON.parse(localStorage.getItem(PREFS_KEY) || '{}') };
    } catch {
        return { arabic: true, size: 3 };
    }
}
function savePrefs(p) {
    try { localStorage.setItem(PREFS_KEY, JSON.stringify(p)); } catch { /* private mode: fine */ }
}

/** Which chapter holds hadith number n (chapter 0 of Bukhari is the source's "no chapter" bucket — tried last). */
function chapterFor(sections, n) {
    const hit = sections.find((s) => s.n !== 0 && n >= s.lo && n <= s.hi);
    return hit ? hit.n : (sections.some((s) => s.n === 0) ? 0 : null);
}

const bookCache = {};

/** /hadith/{book}: chapter list + search (number jumps; words load the whole Bengali book once, ~2 MB). */
export function hadithBook(cfg) {
    return {
        q: '',
        query: '',
        searching: false,
        failed: false,
        message: '',
        results: [],
        total: 0,
        bnNum,
        filtered() {
            const q = norm(this.q.trim());
            if (!q) return cfg.sections;
            return cfg.sections.filter((s) => norm(`${s.n} ${s.bn} ${s.en}`).includes(q));
        },
        url(c, n = null) {
            return cfg.chapterUrl.replace('__C__', c) + (n !== null ? `#h${n}` : '');
        },
        clear() {
            this.query = ''; this.results = []; this.total = 0; this.message = ''; this.failed = false;
        },
        async search() {
            const raw = this.query.trim();
            this.results = []; this.total = 0; this.message = ''; this.failed = false;
            if (!raw) return;
            const asNum = latinDigits(raw);
            if (/^\d+(\.\d+)?$/.test(asNum)) {
                const n = Number(asNum);
                const c = chapterFor(cfg.sections, n);
                if (c === null || n < 1) { this.message = cfg.t.no_number; return; }
                window.location.href = this.url(c, n);
                return;
            }
            const words = norm(raw).split(/\s+/).filter(Boolean);
            if (words.join('').length < 2) { this.message = cfg.t.search_short; return; }
            this.searching = true;
            try {
                bookCache[cfg.book] ??= fetchJson(`${cfg.cdn}/editions/ben-${cfg.book}.min.json`).then((d) => d.hadiths
                    .filter((h) => h.text && h.text.trim())
                    .map((h) => ({ n: h.hadithnumber, c: h.reference?.book ?? 0, text: clean(h.text), key: norm(h.text) })));
                const all = await bookCache[cfg.book];
                const hits = all.filter((h) => words.every((w) => h.key.includes(w)));
                this.total = hits.length;
                this.results = hits.slice(0, 50).map((h) => ({ n: h.n, c: h.c, html: snippet(h.text, words) }));
                if (!hits.length) this.message = cfg.t.no_match;
            } catch {
                delete bookCache[cfg.book];
                this.failed = true;
            } finally {
                this.searching = false;
            }
        },
    };
}

/** ~220 characters around the first hit, escaped, with every word marked. */
function snippet(text, words) {
    const t = text.normalize('NFC');
    const k = norm(t);
    const at = Math.max(0, k.indexOf(words[0]));
    const start = Math.max(0, at - 80);
    let part = t.slice(start, start + 220);
    let html = esc(part);
    for (const w of words) {
        const re = new RegExp(esc(w).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
        html = html.replace(re, (m) => `<mark>${m}</mark>`);
    }
    return (start > 0 ? '… ' : '') + html + (start + 220 < t.length ? ' …' : '');
}

/** /hadith/{book}/{chapter}: the chapter's hadiths, Arabic + Bengali side by side in time. */
export function hadithChapter(cfg) {
    return {
        loading: true,
        failed: false,
        items: [],
        prefs: loadPrefs(),
        settingsOpen: false,
        copiedId: null,
        cfgBook: cfg.bookName,
        editionName: (key) => cfg.editions?.[key] ?? key,
        toast: '',
        bnNum,
        gradeText,
        graderName,
        gradeTone,
        init() {
            this.$watch('prefs', (p) => savePrefs(p), { deep: true });
            this.load();
        },
        async load() {
            this.loading = true; this.failed = false;
            const base = `${cfg.cdn}/editions`;
            try {
                const [bn, ar] = await Promise.all([
                    fetchJson(`${base}/ben-${cfg.book}/sections/${cfg.chapter}.min.json`),
                    fetchJson(`${base}/ara-${cfg.book}/sections/${cfg.chapter}.min.json`).catch(() => ({ hadiths: [] })),
                ]);
                const arabic = new Map(ar.hadiths.map((h) => [h.hadithnumber, h.text]));
                this.items = bn.hadiths
                    .filter((h) => h.text && h.text.trim())
                    .map((h) => ({
                        n: h.hadithnumber,
                        ...(({ text, editions }) => ({ bn: clean(text), editions }))(splitEditions(h.text.trim())),
                        ar: (arabic.get(h.hadithnumber) || '').trim(),
                        grades: (h.grades || []).filter((g) => g.grade).map((g) => ({ name: g.name, ...gradeParts(g.grade) })),
                    }));
                this.loading = false;
                this.$nextTick(() => this.jumpToHash());
            } catch {
                this.loading = false;
                this.failed = true;
            }
        },
        jumpToHash() {
            const id = decodeURIComponent(location.hash.slice(1));
            const el = id && document.getElementById(id);
            if (!el) return;
            el.classList.add('hadith-target');
            // Instant (the page is scroll-smooth), and once more after the Arabic font arrives and reflows the cards above.
            const go = () => el.scrollIntoView({ block: 'start', behavior: 'instant' });
            go();
            document.fonts?.ready.then(() => requestAnimationFrame(go));
        },
        link(h) {
            return `${cfg.url}#h${h.n}`;
        },
        ref(h) {
            const eds = h.editions.map((e) => `${this.editionName(e.key)} ${e.no}`).join(', ');
            return `— ${cfg.bookName}, ${cfg.t.hadith_n.replace(':n', bnNum(h.n))}` + (eds ? ` (${eds})` : '');
        },
        async copy(h) {
            const text = [h.ar, h.bn, this.ref(h), this.link(h)].filter(Boolean).join('\n\n');
            try {
                await navigator.clipboard.writeText(text);
                this.copiedId = h.n;
                setTimeout(() => { if (this.copiedId === h.n) this.copiedId = null; }, 1800);
            } catch { /* clipboard blocked: nothing to do */ }
        },
        async share(h) {
            const data = { title: `${cfg.bookName} ${bnNum(h.n)}`, text: `${h.bn}\n\n${this.ref(h)}`, url: this.link(h) };
            if (navigator.share) {
                try { await navigator.share(data); this.shared('native', h); } catch { /* cancelled */ }
                return;
            }
            try {
                await navigator.clipboard.writeText(this.link(h));
                this.shared('copy_link', h);
                this.flash(cfg.t.link_copied);
            } catch { /* ignore */ }
        },
        shared(method, h) { window.track('share', { method, content_type: 'hadith', item_id: `${location.pathname.split('/')[2]}:${h.n}` }); },
        flash(msg) {
            this.toast = msg;
            setTimeout(() => { if (this.toast === msg) this.toast = ''; }, 2000);
        },
    };
}
