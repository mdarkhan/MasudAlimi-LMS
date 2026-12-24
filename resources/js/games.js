// খেলাঘর (owner 2026-12-11): one screen component for every daily game. The server checks each round and only then
// reveals its key; this file just shows the round, posts the answer and draws the result. Verses for "আয়াত চেনো" are
// fetched straight from Al Quran Cloud (like the reader) — nothing is stored or proxied.

const API = 'https://api.alquran.cloud/v1/ayah/';

export function gameScreen(cfg) {
    return {
        game: cfg.game,
        rounds: cfg.rounds,
        results: cfg.answers || [],
        i: (cfg.answers || []).length,
        picked: [],
        lastResult: null,
        busy: false,
        error: '',
        streak: cfg.streak || 0,
        copied: false,
        verses: {},
        audio: null,
        playing: false,

        init() {
            if (this.game === 'ayah') {
                this.loadVerse(this.i);
                this.loadVerse(this.i + 1);
            }
        },

        get round() { return this.rounds[this.i] || null; },
        get finished() { return this.results.length >= this.rounds.length && ! this.lastResult; },
        get score() { return this.results.filter((r) => r.correct).length; },
        get answered() { return !! this.lastResult; },

        num(n) { return cfg.bn ? String(n).replace(/[0-9]/g, (c) => '০১২৩৪৫৬৭৮৯'[c]) : String(n); },
        t(key, vars = {}) {
            let s = cfg.strings[key] || key;
            for (const [k, v] of Object.entries(vars)) s = s.replace(':' + k, v);
            return s;
        },

        toggle(id) {
            if (this.answered || this.busy) return;
            if (this.round.multiple) {
                this.picked = this.picked.includes(id) ? this.picked.filter((x) => x !== id) : [...this.picked, id];
            } else {
                this.picked = [id];
            }
        },

        async submit(given) {
            if (this.busy || this.answered) return;
            this.busy = true;
            this.error = '';
            try {
                const r = await fetch(cfg.answerUrl, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ puzzle: cfg.puzzle, round: this.i, given }),
                });
                const data = await r.json().catch(() => ({}));
                if (! r.ok) { this.error = data.message || this.t('error'); return; }
                this.lastResult = { given, correct: data.correct, reveal: data.reveal };
                this.results = [...this.results, this.lastResult];
                if (this.results.length === this.rounds.length) window.track('game_complete', { game_name: this.game });
                if (data.streak !== undefined) this.streak = data.streak;
                if (this.game === 'ayah') this.stopAudio();
            } catch (e) {
                this.error = this.t('error');
            } finally {
                this.busy = false;
            }
        },

        next() {
            // After the last round just close it — `finished` turns true; never step past the final round.
            if (this.i + 1 >= this.rounds.length) { this.lastResult = null; return; }
            this.i++;
            this.picked = [];
            this.lastResult = null;
            this.error = '';
            if (this.game === 'ayah') {
                this.loadVerse(this.i);
                this.loadVerse(this.i + 1);
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        // Daily 5: how an option looks once answered.
        optionState(id) {
            if (! this.lastResult) return this.picked.includes(id) ? 'picked' : '';
            if (this.lastResult.reveal.correct_ids.includes(id)) return 'right';
            return this.picked.includes(id) ? 'wrong' : '';
        },

        // আয়াত চেনো: Arabic text, recitation and Bengali meaning, one request per verse.
        async loadVerse(i) {
            const r = this.rounds[i];
            if (! r || this.verses[r.verse]) return;
            this.verses = { ...this.verses, [r.verse]: { loading: true } };
            try {
                const res = await fetch(API + r.verse + '/editions/quran-uthmani,ar.alafasy,bn.bengali');
                const json = await res.json();
                const [ar, audio, bn] = json.data;
                this.verses = { ...this.verses, [r.verse]: { text: ar.text, audio: audio.audio, meaning: bn.text } };
            } catch (e) {
                this.verses = { ...this.verses, [r.verse]: { failed: true } };
            }
        },
        retryVerse() {
            const v = this.round?.verse;
            if (! v) return;
            const copy = { ...this.verses };
            delete copy[v];
            this.verses = copy;
            this.loadVerse(this.i);
        },
        get verse() { return this.round ? (this.verses[this.round.verse] || { loading: true }) : {}; },
        toggleAudio() {
            if (! this.verse.audio) return;
            if (this.playing) { this.stopAudio(); return; }
            this.audio = new Audio(this.verse.audio);
            this.audio.addEventListener('ended', () => { this.playing = false; });
            this.audio.play().then(() => { this.playing = true; }).catch(() => { this.playing = false; });
        },
        stopAudio() {
            if (this.audio) { this.audio.pause(); this.audio = null; }
            this.playing = false;
        },
        choiceState(id) {
            if (! this.lastResult) return '';
            if (id === this.lastResult.reveal.surah) return 'right';
            return id === this.lastResult.given ? 'wrong' : '';
        },

        shareText() {
            const squares = this.results.map((r) => (r.correct ? '🟩' : '🟥')).join('');
            return `${cfg.title} ${cfg.numberLabel}\n${this.num(this.score)}/${this.num(this.rounds.length)} ${squares}\n${cfg.shareUrl}`;
        },
        async share() {
            const text = this.shareText();
            try {
                if (navigator.share) { await navigator.share({ text }); window.track('share', { method: 'native', content_type: 'game', item_id: this.game }); return; }
            } catch (e) { /* cancelled — fall back to copying */ }
            try {
                await navigator.clipboard.writeText(text);
                this.copied = true;
                window.track('share', { method: 'copy', content_type: 'game', item_id: this.game });
                setTimeout(() => { this.copied = false; }, 2000);
            } catch (e) { /* clipboard blocked */ }
        },
    };
}
