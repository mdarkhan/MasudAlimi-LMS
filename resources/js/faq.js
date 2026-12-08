/*
 * FAQ (owner 2026-12-08): the admin manager and the student help page. Search is forgiving about how Bengali is typed:
 * NFC-normalised, case-insensitive, Bengali and Latin digits treated alike, every word must appear (any order).
 */
const BN = '০১২৩৪৫৬৭৮৯';
export const fold = (s) => String(s ?? '').normalize('NFC').toLowerCase().replace(/[০-৯]/g, (d) => BN.indexOf(d)).replace(/\s+/g, ' ').trim();
const words = (q) => fold(q).split(' ').filter(Boolean);
const matches = (text, ws) => ws.every((w) => text.includes(w));
const GRADS = {
    emerald: 'from-emerald-400 to-teal-600', sky: 'from-sky-400 to-blue-600', violet: 'from-violet-400 to-purple-600',
    amber: 'from-amber-400 to-orange-500', rose: 'from-rose-400 to-pink-600', teal: 'from-teal-400 to-cyan-600',
    indigo: 'from-indigo-400 to-blue-700', slate: 'from-slate-400 to-slate-600',
};

export function faqAdmin(cfg) {
    const rows = Object.fromEntries(Object.entries(cfg.rows).map(([id, r]) => [id, { ...r, t: fold(r.t) }]));
    return {
        cfg,
        q: '',
        filter: 'all',
        faqOpen: false,
        secOpen: false,
        form: { id: null, question: '', answer: '', section: '', audience: 'students', published: true },
        sec: { id: null, name: '', icon: 'document', color: 'emerald' },
        init() {
            const r = cfg.reopen;
            if (r?.kind === 'faq') { this.form = { ...this.form, ...r.data }; this.faqOpen = true; }
            if (r?.kind === 'section') { this.sec = { ...this.sec, ...r.data }; this.secOpen = true; }
        },
        filtering() { return this.q.trim() !== '' || this.filter !== 'all'; },
        visible(id) {
            const r = rows[id];
            if (!r) return false;
            const f = this.filter;
            if (f === 'published' && !r.p) return false;
            if (f === 'draft' && r.p) return false;
            if (f === 'students' && !(r.p && r.a !== 'public')) return false;
            if (f === 'public' && !(r.p && r.a !== 'students')) return false;
            if (f === 'needs_work' && !r.w) return false;
            return matches(r.t, words(this.q));
        },
        anyVisible() { return !this.filtering() || Object.keys(rows).some((id) => this.visible(id)) || Object.keys(rows).length === 0; },
        openFaq(id = null, section = '') {
            this.form = id ? { ...cfg.faqs[id] } : { id: null, question: '', answer: '', section, audience: 'students', published: true };
            this.faqOpen = true;
            this.$nextTick(() => this.$refs.question?.focus());
        },
        openSection(id = null) {
            this.sec = id ? { ...cfg.sections[id] } : { id: null, name: '', icon: 'document', color: 'emerald' };
            this.secOpen = true;
            this.$nextTick(() => this.$refs.secName?.focus());
        },
        closeAll() { this.faqOpen = false; this.secOpen = false; },
        grad(c) { return GRADS[c] || GRADS.emerald; },
        num(n) { return document.documentElement.lang === 'en' ? String(n) : String(n).replace(/\d/g, (d) => BN[d]); },
    };
}

export function faqHelp(cfg) {
    const items = cfg.items.map((it) => ({ ...it, qf: fold(it.q), af: fold(it.a) }));
    return {
        cfg,
        q: '',
        section: 'all',
        open: null,
        votes: { ...cfg.mine },
        voted: {},
        copied: null,
        init() {
            const m = location.hash.match(/^#faq-(\d+)$/);
            if (m && items.some((i) => i.id === +m[1])) {
                this.open = +m[1];
                this.$nextTick(() => document.getElementById(`faq-${m[1]}`)?.scrollIntoView({ block: 'center' }));
            }
        },
        get searching() { return words(this.q).length > 0; },
        /** Visible answers: search first (question hits rank above answer-only hits), else the chosen section. */
        get results() {
            const ws = words(this.q);
            if (ws.length) {
                return items
                    .filter((i) => matches(`${i.qf} ${i.af}`, ws))
                    // rank: every word in the question first, then by how many searched words the question itself has
                    .map((i) => ({ i, s: (matches(i.qf, ws) ? 100 : 0) + ws.filter((w) => i.qf.includes(w)).length })).sort((a, b) => b.s - a.s).map((x) => x.i);
            }
            return this.section === 'all' ? items : items.filter((i) => String(i.s) === this.section);
        },
        inSection(sid) { return this.results.filter((i) => String(i.s) === String(sid)); },
        count(sid) { return items.filter((i) => String(i.s) === String(sid)).length; },
        sectionName(sid) { return cfg.sectionNames[sid] || ''; },
        jump(id) { this.q = ''; this.section = 'all'; this.open = id; this.$nextTick(() => document.getElementById(`faq-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'center' })); },
        toggle(id) { this.open = this.open === id ? null : id; },
        /** Escape, then wrap every searched word in <mark> (matching on the folded text, same length as the original). */
        hl(text) {
            const esc = String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const ws = words(this.q).sort((a, b) => b.length - a.length);
            if (!ws.length) return esc;
            const pattern = ws.map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\d/g, (d) => `[${d}${BN[d]}]`)).join('|');
            return esc.normalize('NFC').replace(new RegExp(`(${pattern})`, 'gi'), '<mark class="faq-mark">$1</mark>');
        },
        async vote(id, helpful) {
            this.votes[id] = helpful;
            this.voted[id] = helpful ? 'yes' : 'no';
            await fetch(cfg.voteUrl.replace('__ID__', id), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ helpful }),
            }).catch(() => {});
        },
        async copyLink(id) {
            await navigator.clipboard?.writeText(`${location.origin}${location.pathname}#faq-${id}`);
            this.copied = id;
            setTimeout(() => { if (this.copied === id) this.copied = null; }, 1600);
        },
        num(n) { return document.documentElement.lang === 'en' ? String(n) : String(n).replace(/\d/g, (d) => BN[d]); },
    };
}
