/*
 * What a student actually played of a class (owner 2027-01-01), for হাজিরা and course completion.
 *
 * Recorder keeps the stretches [start, end] (seconds of the class) that played. A jump of more than a few seconds (a seek,
 * a skip, a new start) begins a new stretch, so the server never gets time that did not play. The server merges the
 * stretches with what it had and checks them against its own clock (MediaProgressService); nothing here is trusted.
 * Reporter sends them every 15 s while playing, and once more when the page is hidden or closed.
 */

/** The biggest step between two readings of the clock that still counts as playing on (2× speed, a slow tab). */
export const MAX_STEP = 3;

export class Recorder {
    constructor() {
        this.done = [];
        this.open = null;
        this.last = null;
    }

    /** The player is playing and is at `t` seconds. */
    tick(t) {
        if (!Number.isFinite(t) || t < 0) return;
        const step = this.last === null ? null : t - this.last;
        if (this.open && step !== null && step > 0 && step <= MAX_STEP) {
            this.open[1] = t;
        } else if (!(this.open && step === 0)) {
            this.stop();
            this.open = [t, t];
        }
        this.last = t;
    }

    /** Paused, ended or seeking: the current stretch is over. */
    stop() {
        if (this.open && this.open[1] > this.open[0]) this.done.push(this.open);
        this.open = null;
        this.last = null;
    }

    /** The stretches since the last take (the one still playing carries on from where it is now). */
    take() {
        const out = [...this.done];
        if (this.open && this.open[1] > this.open[0]) {
            out.push([this.open[0], this.open[1]]);
            this.open = [this.open[1], this.open[1]];
        }
        this.done = [];
        return out.map(([a, b]) => [Math.round(a * 10) / 10, Math.round(b * 10) / 10]).filter(([a, b]) => b > a);
    }
}

/**
 * Sends what played. cfg: { url, kind: 'audio'|'video', duration: () => seconds }.
 * Window events: `presence-progress` with the server's answer; `lesson-heard` once the server has ticked the class done.
 */
export const reporter = (cfg) => {
    const rec = new Recorder();
    let timer = null;
    let sending = false;
    let heard = false;
    const token = () => document.querySelector('meta[name=csrf-token]')?.content || '';

    const send = async () => {
        if (sending) return;
        const segments = rec.take();
        if (!segments.length) return;
        sending = true;
        try {
            const r = await fetch(cfg.url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token() },
                body: JSON.stringify({ kind: cfg.kind, duration: cfg.duration() || null, segments }),
            });
            if (!r.ok) return;
            const j = await r.json();
            window.dispatchEvent(new CustomEvent('presence-progress', { detail: j }));
            if (j.done && !heard) {
                heard = true;
                window.dispatchEvent(new CustomEvent('lesson-heard'));
            }
        } catch {
            // Offline for a moment: those seconds are lost, the next report goes on from here.
        } finally {
            sending = false;
        }
    };

    // The page is going away: one last report that survives the close.
    const beacon = () => {
        rec.stop();
        const segments = rec.take();
        if (!segments.length || !navigator.sendBeacon) return;
        const body = new FormData();
        body.append('_token', token());
        body.append('kind', cfg.kind);
        body.append('duration', String(cfg.duration() || ''));
        body.append('segments', JSON.stringify(segments));
        navigator.sendBeacon(cfg.url, body);
    };
    window.addEventListener('pagehide', beacon);
    document.addEventListener('visibilitychange', () => { if (document.hidden) send(); });

    return {
        tick(t) {
            rec.tick(t);
            if (!timer) timer = setInterval(send, 15000);
        },
        pause() {
            rec.stop();
            clearInterval(timer);
            timer = null;
            send();
        },
        seek() { rec.stop(); },
    };
};

/*
 * A YouTube class. The embed (enablejsapi=1) tells the page, by postMessage, whether it plays and where it is; we only
 * ask it to ("listening"), so no YouTube script is loaded into the site and its security policy stays as it is.
 * cfg: { url } and the iframe as $refs.frame.
 */
const YT_ORIGIN = /^https:\/\/www\.youtube(-nocookie)?\.com$/;
const PLAYING = 1;

export const youtubeTracker = (cfg) => ({
    init() {
        const frame = this.$refs.frame;
        let state = -1;
        let length = 0;
        const report = reporter({ url: cfg.url, kind: 'video', duration: () => length });
        const hello = () => frame.contentWindow?.postMessage(JSON.stringify({ event: 'listening', id: 'presence', channel: 'widget' }), '*');
        frame.addEventListener('load', () => { hello(); setTimeout(hello, 1500); });
        hello();
        window.addEventListener('message', (e) => {
            if (e.source !== frame.contentWindow || !YT_ORIGIN.test(e.origin) || typeof e.data !== 'string') return;
            let msg;
            try { msg = JSON.parse(e.data); } catch { return; }
            const info = msg.event === 'onStateChange' ? { playerState: msg.info } : (msg.event === 'infoDelivery' ? msg.info : null);
            if (!info || typeof info !== 'object') return;
            if (Number.isFinite(info.duration) && info.duration > 0) length = info.duration;
            if (Number.isInteger(info.playerState) && info.playerState !== state) {
                state = info.playerState;
                if (state !== PLAYING) report.pause();
            }
            if (state === PLAYING && Number.isFinite(info.currentTime)) report.tick(info.currentTime);
        });
    },
});
