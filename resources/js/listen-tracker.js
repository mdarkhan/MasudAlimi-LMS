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
 * A YouTube class: the IFrame API tells whether it plays and where it is. cfg: { url, videoId } (the iframe is $refs.frame).
 */
let ytReady = null;
const loadYouTube = () => {
    ytReady ??= new Promise((resolve) => {
        if (window.YT?.Player) return resolve(window.YT);
        const prev = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => { prev?.(); resolve(window.YT); };
        const s = document.createElement('script');
        s.src = 'https://www.youtube.com/iframe_api';
        s.async = true;
        document.head.appendChild(s);
    });
    return ytReady;
};

export const youtubeTracker = (cfg) => ({
    init() {
        let player = null;
        let poll = null;
        const report = reporter({ url: cfg.url, kind: 'video', duration: () => player?.getDuration?.() || 0 });
        loadYouTube().then((YT) => {
            player = new YT.Player(this.$refs.frame, {
                events: {
                    onStateChange: (e) => {
                        clearInterval(poll);
                        if (e.data === YT.PlayerState.PLAYING) {
                            const read = () => report.tick(player.getCurrentTime());
                            read();
                            poll = setInterval(read, 1000);
                        } else {
                            report.pause();
                        }
                    },
                },
            });
        });
    },
});
