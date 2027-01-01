import Alpine from 'alpinejs';
import { reporter } from './listen-tracker';

/*
 * Lesson audio — the admin uploader and the student player.
 *
 * Uploader: the file goes from the browser STRAIGHT to Cloudflare R2 with a signed PUT URL the server
 * hands out (POST begin → PUT to R2 with progress → POST complete). The server never receives the
 * bytes, so a two-hour phone recording uploads the same as a short one.
 */

export const fmtBytes = (b) => {
    const u = ['B', 'KB', 'MB', 'GB'];
    let i = 0;
    while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
    return (i === 0 ? Math.round(b) : b.toFixed(b >= 100 ? 0 : 1)) + ' ' + u[i];
};

export const fmtTime = (s) => {
    if (!isFinite(s) || s < 0) s = 0;
    s = Math.floor(s);
    const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return h > 0 ? `${h}:${pad(m)}:${pad(sec)}` : `${m}:${pad(sec)}`;
};

export const bnDigits = (str) => document.documentElement.lang === 'en'
    ? String(str)
    : String(str).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);

/** Read an audio file's length locally (no upload needed); null when the browser can't tell. */
export const readDuration = (file) => new Promise((resolve) => {
    const url = URL.createObjectURL(file);
    const a = new Audio();
    const done = (v) => { URL.revokeObjectURL(url); resolve(v); };
    const timer = setTimeout(() => done(null), 6000);
    a.preload = 'metadata';
    a.onloadedmetadata = () => { clearTimeout(timer); done(isFinite(a.duration) ? a.duration : null); };
    a.onerror = () => { clearTimeout(timer); done(null); };
    a.src = url;
});

/** PUT a file to its signed bucket URL. Resolves true (stored), false (failed) or null (aborted). */
export const putFile = (signed, file, onProgress, onStart) => new Promise((resolve) => {
    const xhr = new XMLHttpRequest();
    onStart(xhr);
    xhr.open('PUT', signed.url);
    Object.entries(signed.headers || {}).forEach(([k, v]) => xhr.setRequestHeader(k, v));
    xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e); };
    xhr.onload = () => resolve(xhr.status >= 200 && xhr.status < 300);
    xhr.onerror = () => resolve(false);
    xhr.onabort = () => resolve(null);
    xhr.send(file);
});

Alpine.data('audioUploader', (cfg) => ({
    current: cfg.current,          // {id, name, size, duration, play_url} or null
    initialId: cfg.current?.id ?? null,
    state: 'idle',                  // idle | reading | uploading | finishing | error
    error: '',
    dragging: false,
    progress: 0,
    loadedLabel: '',
    speedLabel: '',
    etaLabel: '',
    pendingName: '',
    xhr: null,
    pendingId: null,
    kbps: 0,                        // the chosen file's bitrate, for the "record at lower quality" tip

    init() {
        // Never let the lesson be saved while a file is still on its way.
        this.$el.closest('form')?.addEventListener('submit', (e) => {
            if (this.busy) {
                e.preventDefault();
                alert(cfg.t.wait);
            }
        });
        window.addEventListener('beforeunload', (e) => { if (this.busy) { e.preventDefault(); e.returnValue = ''; } });
    },

    get busy() { return ['reading', 'uploading', 'finishing'].includes(this.state); },
    digits(v) { return bnDigits(v); },
    get heavy() { return this.kbps > 100; },

    choose() { this.$refs.input.click(); },

    drop(e) {
        this.dragging = false;
        const f = e.dataTransfer?.files?.[0];
        if (f) this.start(f);
    },

    picked(e) {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (f) this.start(f);
    },

    fail(message) {
        this.state = 'error';
        this.error = message;
        this.xhr = null;
    },

    async start(file) {
        if (this.busy) return;
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!cfg.types.includes(ext)) return this.fail(cfg.t.badType);
        if (file.size > cfg.maxBytes) return this.fail(cfg.t.tooBig);

        this.error = '';
        this.pendingName = file.name;
        this.state = 'reading';
        this.progress = 0;
        const duration = await readDuration(file);
        this.kbps = duration ? Math.round((file.size * 8) / duration / 1000) : 0;

        let begin;
        try {
            const res = await fetch(cfg.beginUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
                body: JSON.stringify({ name: file.name, size: file.size, duration }),
            });
            begin = await res.json().catch(() => ({}));
            if (!res.ok) return this.fail(begin?.errors?.file?.[0] || begin?.message || cfg.t.failed);
        } catch {
            return this.fail(cfg.t.offline);
        }
        this.pendingId = begin.id;

        this.state = 'uploading';
        const started = performance.now();
        const ok = await putFile(begin, file, (e) => {
            this.progress = Math.round((e.loaded / e.total) * 100);
            const secs = (performance.now() - started) / 1000;
            const rate = secs > 0.5 ? e.loaded / secs : 0;
            this.loadedLabel = bnDigits(`${fmtBytes(e.loaded)} / ${fmtBytes(e.total)}`);
            this.speedLabel = rate ? bnDigits(`${fmtBytes(rate)}/s`) : '';
            this.etaLabel = rate ? bnDigits(fmtTime((e.total - e.loaded) / rate)) : '';
        }, (xhr) => { this.xhr = xhr; });
        this.xhr = null;

        if (ok === null) return; // cancelled — cancel() already cleaned up
        if (!ok) {
            this.discard(this.pendingId);
            return this.fail(cfg.corsOk ? cfg.t.failed : cfg.t.cors);
        }

        this.state = 'finishing';
        try {
            const res = await fetch(cfg.completeUrl.replace('__ID__', this.pendingId), {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) return this.fail(data?.errors?.file?.[0] || cfg.t.failed);

            // A file uploaded earlier in this same visit (never saved to the lesson) is no longer needed.
            if (this.current && this.current.id !== this.initialId) this.discard(this.current.id);
            this.current = data;
            this.pendingId = null;
            this.state = 'idle';
            this.fillDuration(data.seconds);
        } catch {
            this.fail(cfg.t.offline);
        }
    },

    cancel() {
        if (this.xhr) this.xhr.abort();
        if (this.pendingId) this.discard(this.pendingId);
        this.pendingId = null;
        this.state = 'idle';
        this.progress = 0;
    },

    remove() {
        if (this.current && this.current.id !== this.initialId) this.discard(this.current.id);
        this.current = null;
    },

    discard(id) {
        if (!id) return;
        fetch(cfg.cancelUrl.replace('__ID__', id), {
            method: 'DELETE',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        }).catch(() => {});
    },

    /** Fill the lesson's length fields from the file when staff left them empty. */
    fillDuration(seconds) {
        if (!seconds) return;
        const form = this.$el.closest('form');
        const minutes = form?.querySelector('[name="duration_minutes"]');
        const label = form?.querySelector('[name="duration_label"]');
        if (minutes && !minutes.value) minutes.value = Math.max(1, Math.round(seconds / 60));
        if (label && !label.value) {
            const h = Math.floor(seconds / 3600), m = Math.round((seconds % 3600) / 60);
            label.value = bnDigits(h > 0 ? `${h} ${cfg.t.hour} ${m} ${cfg.t.minute}` : `${Math.max(1, m)} ${cfg.t.minute}`);
        }
    },
}));

/*
 * Student player: big play button, seek bar, ±15 s, speed, and it remembers where each student
 * stopped (localStorage, per lesson) so a long lecture can be finished later.
 */
Alpine.data('audioPlayer', (cfg) => ({
    playing: false,
    loading: false,
    ready: false,
    failed: false,
    current: 0,
    duration: cfg.seconds || 0,
    rate: 1,
    rates: [1, 1.25, 1.5, 1.75, 2, 0.75],
    resumeAt: 0,
    lastSaved: 0,
    heard: false,
    report: null,

    init() {
        const a = this.$refs.audio;
        this.report = cfg.listenUrl ? reporter({ url: cfg.listenUrl, kind: 'audio', duration: () => (isFinite(a.duration) ? a.duration : 0) }) : null;
        const saved = parseFloat(localStorage.getItem(cfg.key) || '0');
        if (saved > 5) this.resumeAt = saved;
        this.rate = parseFloat(localStorage.getItem('audio-rate') || '1') || 1;

        a.addEventListener('loadedmetadata', () => { if (isFinite(a.duration)) this.duration = a.duration || this.duration; this.ready = true; });
        a.addEventListener('timeupdate', () => {
            this.current = a.currentTime;
            if (!a.paused && !a.seeking) this.report?.tick(a.currentTime);
            // Heard 90 %: the lesson page marks it "done listening" (once per page). With হাজিরা on, the server decides
            // from what really played (listen-tracker), not from where the bar is.
            if (!this.heard && a.duration && a.currentTime / a.duration >= 0.9) {
                this.heard = true;
                window.track('lesson_complete', { lesson_name: cfg.title }, { once: true });
                if (!this.report) window.dispatchEvent(new CustomEvent('lesson-heard'));
            }
            if (Math.abs(a.currentTime - this.lastSaved) > 5) {
                this.lastSaved = a.currentTime;
                localStorage.setItem(cfg.key, String(a.currentTime));
            }
        });
        a.addEventListener('waiting', () => { this.loading = true; });
        a.addEventListener('playing', () => { this.loading = false; this.playing = true; window.track('lesson_start', { lesson_name: cfg.title }, { once: true }); });
        a.addEventListener('pause', () => { this.playing = false; this.report?.pause(); });
        a.addEventListener('seeking', () => { this.report?.seek(); });
        a.addEventListener('ended', () => { this.playing = false; localStorage.removeItem(cfg.key); this.resumeAt = 0; this.report?.pause(); });
        a.addEventListener('error', () => { this.failed = true; this.loading = false; });

        if ('mediaSession' in navigator) {
            navigator.mediaSession.metadata = new MediaMetadata({ title: cfg.title, artist: cfg.artist });
        }
    },

    async toggle() {
        const a = this.$refs.audio;
        if (a.paused) {
            a.playbackRate = this.rate;
            if (this.resumeAt && a.currentTime < 1) { a.currentTime = this.resumeAt; }
            this.resumeAt = 0;
            this.loading = true;
            try { await a.play(); } catch { this.loading = false; }
        } else {
            a.pause();
        }
    },

    startOver() {
        this.resumeAt = 0;
        localStorage.removeItem(cfg.key);
        this.$refs.audio.currentTime = 0;
        this.toggle();
    },

    seek(e) {
        this.$refs.audio.currentTime = (parseFloat(e.target.value) / 1000) * (this.duration || 0);
    },

    skip(sec) {
        const a = this.$refs.audio;
        a.currentTime = Math.min(Math.max(0, a.currentTime + sec), this.duration || a.duration || 0);
    },

    cycleRate() {
        const i = this.rates.indexOf(this.rate);
        this.rate = this.rates[(i + 1) % this.rates.length];
        this.$refs.audio.playbackRate = this.rate;
        localStorage.setItem('audio-rate', String(this.rate));
    },

    get percent() { return this.duration ? (this.current / this.duration) * 100 : 0; },
    time(s) { return bnDigits(fmtTime(s)); },
    rateLabel() { return bnDigits(this.rate + '×'); },
}));
