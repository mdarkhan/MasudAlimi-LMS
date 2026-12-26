// Admin → new student (owner 2026-12-25) and "put an existing student on a course" (2026-12-26): which fields the chosen course
// needs, the rest still to pay after a part scholarship, and whether a typed roll is still free — told while typing, before the
// rest is filled in. The server checks everything again when saving.
export const studentEntry = (cfg) => ({
    rules: cfg.rules, course: cfg.course, fee: cfg.fee, method: cfg.method, attendance: cfg.attendance, mode: cfg.mode,
    percent: cfg.percent ?? '', rest: cfg.rest ?? 'now', roll: cfg.roll ?? '', rollState: '', rollText: '', sending: false, asked: 0, timer: null,

    init() { if (this.roll.trim()) this.askRoll(); },
    get rule() { return this.rules[this.course] || { gated: false, fee: 0, attendance: false, reason: false, accounts: [] }; },
    get paying() { return this.rule.fee > 0 && (['paid', 'fund_full', 'fund_part'].includes(this.fee) || (this.fee === 'scholarship' && this.rest === 'now')); },
    // The rest of the fee after a part scholarship, rounded like the server (CourseEnrollmentRequest::amountDue); null when not known.
    get due() {
        const p = parseInt(String(this.percent).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)), 10);
        if (this.fee !== 'scholarship' || !(this.rule.fee > 0) || !(p >= 1 && p <= 99)) return null;
        return Math.round(this.rule.fee * (100 - p) / 100);
    },
    money(n) { return Number(n).toLocaleString(document.documentElement.lang === 'bn' ? 'bn-BD' : 'en-US'); },

    rollTyped() {
        clearTimeout(this.timer);
        this.asked++;   // an answer still on its way is about the old number
        this.rollState = this.rollText = '';
        if (this.roll.trim()) this.timer = setTimeout(() => this.askRoll(), 300);
    },
    async askRoll() {
        const mine = ++this.asked;
        try {
            const r = await fetch(`${cfg.rollUrl}?roll=${encodeURIComponent(this.roll.trim())}`, { headers: { Accept: 'application/json' } });
            if (!r.ok) return;
            const d = await r.json();
            if (mine !== this.asked) return;
            this.rollState = d.taken ? 'taken' : 'free';
            this.rollText = d.message;
        } catch { /* offline: the server decides on save */ }
    },
});
