// Roll call of one class (owner 2027-01-02): tap, then save once. Nothing is sent before the save button.
export const rollCall = (cfg) => ({
    people: cfg.people,      // id → { status, mode, was, auto: what the site says without a mark, online, find }
    changed: {},             // id → true: differs from what is saved
    group: cfg.group,        // whoever comes to the room first; "all at once" never crosses the two groups
    q: '',
    saving: false,
    failed: false,
    saved: false,

    init() {
        window.addEventListener('beforeunload', (e) => { if (this.count && !this.saving) e.preventDefault(); });
    },
    get count() { return Object.keys(this.changed).length; },

    shown(id) {
        const p = this.people[id];
        if (this.group && p.online !== (this.group === 'online')) return false;
        const plain = (s) => s.toLowerCase().normalize('NFC').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
        return !this.q || plain(p.find).includes(plain(this.q.trim()));
    },
    /** What counts for them now: the mark, else what the site worked out. */
    state(id) { return this.people[id].status ?? this.people[id].auto; },

    /** A second tap on the same mark takes it away again. */
    set(id, status) {
        const p = this.people[id];
        p.status = p.status === status ? null : status;
        this.touch(id);
    },
    flip(id) {
        const p = this.people[id];
        p.mode = p.mode === 'online' ? 'offline' : 'online';
        p.status = 'present';
        this.touch(id);
    },
    touch(id) {
        const p = this.people[id];
        this.saved = this.failed = false;
        if (p.status === p.was.status && (p.status !== 'present' || p.mode === p.was.mode)) delete this.changed[id];
        else this.changed[id] = true;
    },
    /** Everyone in view who has no mark and is not present by listening. */
    all(status) {
        for (const id of Object.keys(this.people)) {
            const p = this.people[id];
            if (p.status !== null || p.auto === 'present' || !this.shown(id)) continue;
            p.status = status;
            this.touch(id);
        }
    },
    total(state) { return Object.keys(this.people).filter((id) => this.state(id) === state).length; },
    digits(n) { return document.documentElement.lang.startsWith('en') ? String(n) : String(n).replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]); },

    async save() {
        if (this.saving || !this.count) return;
        this.saving = true;
        this.failed = false;
        const marks = Object.fromEntries(Object.keys(this.changed).map((id) => [id, { status: this.people[id].status, mode: this.people[id].mode }]));
        try {
            const r = await fetch(cfg.url, {
                method: 'PUT', credentials: 'same-origin', body: JSON.stringify({ marks }),
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            });
            if (!r.ok) throw new Error();
            for (const id of Object.keys(marks)) {
                this.people[id].was = { status: this.people[id].status, mode: this.people[id].mode };
                delete this.changed[id];
            }
            this.saved = true;
        } catch {
            this.failed = true;   // every mark is still on the page
        }
        this.saving = false;
    },
});
