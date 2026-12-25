// Admin → new student (owner 2026-12-25): which fields the chosen course needs, and whether a typed roll is still free —
// told while typing, before the rest is filled in. The server checks the roll again when saving.
export const studentEntry = (cfg) => ({
    rules: cfg.rules, course: cfg.course, fee: cfg.fee, method: cfg.method, attendance: cfg.attendance, mode: cfg.mode,
    roll: cfg.roll, rollState: '', rollText: '', sending: false, asked: 0, timer: null,

    init() { if (this.roll.trim()) this.askRoll(); },
    get rule() { return this.rules[this.course] || { gated: false, fee: 0, attendance: false, reason: false, accounts: [] }; },
    get paying() { return this.rule.fee > 0 && this.fee === 'paid'; },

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
