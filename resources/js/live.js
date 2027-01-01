// Live classes (owner 2026-12-23).
import { loudness, wave } from './live-level';
import { record, recordsAac } from './live-recorder';

/** Countdown on a class page. The server decides when joining opens: at that moment the page simply reloads. */
export const liveCountdown = (cfg) => ({
    left: 0,
    skew: 0,

    init() {
        this.skew = cfg.now - Date.now();   // the visitor's own clock may be wrong
        this.tick();
        const timer = setInterval(() => this.tick() || clearInterval(timer), 1000);
        // Open but still without a link: look again now and then, only while the page is in view.
        if (cfg.waiting) setInterval(() => document.hidden || location.reload(), 30000);
    },
    /** False once there is nothing left to wait for. */
    tick() {
        const now = Date.now() + this.skew;
        this.left = Math.max(0, Math.floor((cfg.starts - now) / 1000));
        if (cfg.opens && now >= cfg.opens + 1000) {
            // a little apart, so a whole class does not reload in the same second
            setTimeout(() => location.reload(), Math.random() * 4000);
            return false;
        }
        return true;
    },
    parts() {
        const digits = (n) => (document.documentElement.lang.startsWith('en') ? String(n) : String(n).replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]));
        const s = this.left;
        const all = [['d', Math.floor(s / 86400)], ['h', Math.floor(s / 3600) % 24], ['m', Math.floor(s / 60) % 60], ['s', s % 60]];
        return all.filter(([k, n]) => k !== 'd' || n > 0).map(([k, n]) => ({ k, n: digits(n), label: cfg.units[k] }));
    },
    /** One line for a list: "২ দিন ৩ ঘণ্টা", and within the last day the seconds too. */
    short() {
        const all = this.parts();
        return (all[0].k === 'd' ? all.slice(0, 2) : all.slice(this.left < 3600 ? 1 : 0)).map((p) => `${p.n} ${p.label}`).join(' ');
    },
});

/** The staff form: offers the course's usual link and says which service a link belongs to. */
export const liveForm = (cfg) => ({
    mode: cfg.mode,
    target: cfg.target,
    url: cfg.url,
    duration: cfg.duration,
    repeat: cfg.repeat,
    offered: null,

    init() {
        this.offer();
        this.$watch('target', () => this.offer());
    },
    /** Fill in the course's last Meet / Zoom link; one typed by hand is never replaced. */
    offer() {
        if (this.url && this.url !== this.offered) return;
        this.offered = cfg.links[this.target] ?? null;
        this.url = this.offered ?? '';
    },
    get service() {
        let host;
        try { host = new URL(this.url.trim()).hostname.toLowerCase(); } catch (e) { return null; }
        if (host === 'meet.google.com') return 'meet';
        if (/(^|\.)zoom\.(us|com)$/.test(host)) return 'zoom';
        if (/(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$/.test(host)) return 'youtube';
        return 'other';
    },
    get overLimit() {
        const limit = { meet: 60, zoom: 40 }[this.service];
        return limit && (Number(this.duration) || Infinity) > limit ? this.service : null;
    },
});

/* ── Our own live audio (owner 2026-12-24) ──────────────────────────────────────────────────────────────────────────
 * The sound travels browser ↔ Cloudflare (WebRTC). Our server only passes the set-up texts, because the Cloudflare key
 * must not reach a browser. The connection objects stay outside Alpine's data: a proxied RTCPeerConnection throws.
 */
const send = async (method, url, body) => {
    const r = await fetch(url, {
        method, credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
    });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error(data.reason || `http_${r.status}`), { status: r.status, reason: data.reason });
    return data;
};

const newPeer = () => new RTCPeerConnection({ iceServers: [{ urls: 'stun:stun.cloudflare.com:3478' }], bundlePolicy: 'max-bundle' });

/** Our network addresses go inside the SDP; two seconds is plenty, and Cloudflare's side is always reachable. */
const gathered = (pc) => new Promise((done) => {
    if (pc.iceGatheringState === 'complete') return done();
    pc.addEventListener('icegatheringstatechange', () => pc.iceGatheringState === 'complete' && done());
    setTimeout(done, 2000);
});

const connected = (pc) => new Promise((done, fail) => {
    const timer = setTimeout(() => fail(new Error('timeout')), 15000);
    const check = () => {
        if (pc.connectionState === 'connected') { clearTimeout(timer); done(); }
        if (['failed', 'closed'].includes(pc.connectionState)) { clearTimeout(timer); fail(new Error('failed')); }
    };
    pc.addEventListener('connectionstatechange', check);
    check();
});

const clock = (seconds) => {
    const pad = (n) => String(n).padStart(2, '0');
    const text = `${seconds >= 3600 ? Math.floor(seconds / 3600) + ':' : ''}${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;
    return document.documentElement.lang.startsWith('en') ? text : text.replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
};

/**
 * A listener. The sound starts by itself (owner 2026-12-29): connecting → playing; waiting = the ustaz is not on air; idle = the
 * listener stopped it; removed = by staff; blocked = the browser plays no sound before a tap, and then any tap on the page does.
 */
export const liveAudio = (cfg) => {
    let pc = null;
    let rev = null;
    let timer = null;
    let attempt = 0;   // a newer connection makes an older one's late answers void
    let packets = 0;
    let quiet = 0;
    let asked = 0;   // when the server was last asked how the class stands
    let draw = null;
    let measuring = false;

    return {
        state: cfg.onAir ? 'connecting' : 'waiting',
        wanted: true,
        heard: false,     // was connected at least once
        needsTap: false,  // this browser will not play before the page is touched
        plain: false,     // this browser does not say how loud it is
        call: null,       // the ustaz's হাজিরা ডাক: { until, answered } while it is open for this student
        answering: false,

        init() {
            this.loop();
            cfg.onAir ? this.connect() : this.check();
            document.addEventListener('visibilitychange', () => document.hidden || !['waiting', 'removed'].includes(this.state) || this.check());
            window.addEventListener('pagehide', () => { fetch(cfg.statusUrl, { method: 'DELETE', keepalive: true, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).catch(() => {}); });
            window.addEventListener('pageshow', (e) => e.persisted && this.check());
            ['click', 'touchend', 'keydown'].forEach((type) => document.addEventListener(type, () => this.touched(), { capture: true, passive: true }));
            this.mayPlay();
            draw = wave(this.$refs.wave);
            setInterval(() => this.measure(), 130);
            // The state badge on the same page says the same (live/_state).
            this.$watch('state', (s) => {
                const phase = { waiting: 'ustaz', idle: 'live', playing: 'live', ended: 'ended' }[s];
                if (phase) this.$dispatch('live-state', { id: cfg.id, phase });
            });
        },
        destroy() {
            clearTimeout(timer);
            this.drop();
        },
        /** Ask before the class begins, not in the middle of its first words. */
        async mayPlay() {
            const Context = window.AudioContext;
            if (!Context || navigator.userActivation?.hasBeenActive) return;
            const probe = new Context();
            await new Promise((done) => setTimeout(done, 400));
            this.needsTap = probe.state !== 'running' && !navigator.userActivation?.hasBeenActive;
            probe.close();
        },
        /** play() inside a tap: phones then also allow the sound that arrives later. */
        touched() {
            if (this.state === 'blocked') return this.unblock();
            if (navigator.userActivation && !navigator.userActivation.hasBeenActive) return;
            if (this.needsTap && ['waiting', 'connecting'].includes(this.state)) {
                const el = this.$refs.audio;
                el.srcObject ??= new MediaStream();
                el.play().catch(() => {});
            }
            this.needsTap = false;
        },
        async measure() {
            if (this.state !== 'playing' || !pc || document.hidden || measuring) return;
            measuring = true;
            let peak;
            try { (await pc.getStats()).forEach((r) => { if (r.type === 'inbound-rtp' && r.audioLevel !== undefined) peak = r.audioLevel; }); } catch (e) { /* closed meanwhile */ }
            measuring = false;
            this.plain = peak === undefined;
            if (!this.plain) draw(loudness(peak * 0.35));   // it is a peak; the scale is for the average
        },
        /** While playing the sound itself is watched; the server is asked when it stops, and otherwise twice a minute. */
        loop() {
            clearTimeout(timer);
            if (this.state === 'ended') return;
            const wait = this.state === 'playing' ? 3000 : 8000 + Math.random() * 4000;
            timer = setTimeout(async () => {
                if (this.state === 'playing') await this.watchSound();
                else if (['idle', 'waiting', 'failed', 'blocked', 'removed'].includes(this.state) && (!document.hidden || this.wanted)) await this.check();
                this.loop();
            }, wait);
        },
        async check(hearing = false) {
            asked = Date.now();
            let s;
            try { s = await send('GET', `${cfg.statusUrl}?on=${this.state === 'playing' ? 1 : 0}`); } catch (e) {
                if (e.status === 404) this.finish();
                return;
            }
            this.call = s.call || null;
            if (s.state === 'removed') return this.out();
            if (s.state !== 'open') return this.finish();
            if (!s.on_air) {
                // Sound still arriving outweighs a late sign of life from the ustaz's page.
                if (!hearing && this.state !== 'connecting') { this.drop(); this.state = 'waiting'; }
            } else if (this.wanted && (['waiting', 'removed'].includes(this.state) || s.rev !== rev)) {
                await this.connect();
            } else if (['waiting', 'removed'].includes(this.state)) {
                this.state = 'idle';
            }
        },
        // "হাজিরা দিন" while the ustaz's call is open (the server checks the time and the enrolment).
        async answerCall() {
            if (!cfg.presenceUrl || this.answering || !this.call || this.call.answered) return;
            this.answering = true;
            try { await send('PUT', cfg.presenceUrl); this.call = { ...this.call, answered: true }; } catch { this.call = null; } finally { this.answering = false; }
        },
        async watchSound() {
            const peer = pc;
            if (!peer) return;
            // Stopped by the phone (a call, the headset pulled out): go on, or ask for a tap.
            if (this.$refs.audio.paused) this.$refs.audio.play().catch(() => { if (peer === pc) this.state = 'blocked'; });
            let now = 0;
            (await peer.getStats()).forEach((r) => { if (r.type === 'inbound-rtp') now += r.packetsReceived || 0; });
            quiet = now > packets ? 0 : quiet + 1;
            packets = now;
            if (quiet < 2 && peer.connectionState !== 'failed') {
                if (Date.now() - asked > 30000) await this.check(true);
                return;
            }
            quiet = 0;
            rev = null;   // even if the ustaz is still on air, this connection is dead: make a new one
            await this.check();
        },
        /** The button after a stop or a failure. */
        listen() {
            this.wanted = true;
            const el = this.$refs.audio;
            el.srcObject = new MediaStream();
            el.play().catch(() => {});
            return this.connect();
        },
        async connect() {
            this.drop();
            const mine = ++attempt;
            this.state = 'connecting';
            const peer = pc = newPeer();
            peer.addEventListener('track', (e) => {
                if (mine !== attempt) return;
                const el = this.$refs.audio;
                el.srcObject = new MediaStream([e.track]);
                el.play().catch(() => { if (mine === attempt) this.state = 'blocked'; });
            });
            try {
                const offer = await send('POST', cfg.listenUrl);
                await peer.setRemoteDescription({ type: 'offer', sdp: offer.sdp });
                await peer.setLocalDescription(await peer.createAnswer());
                await gathered(peer);
                await send('PUT', cfg.listenUrl, { ticket: offer.ticket, sdp: peer.localDescription.sdp });
                await connected(peer);
                if (mine !== attempt) return;
                rev = offer.rev;
                window.track('live_class_join', { method: 'audio' }, { once: true });
                asked = Date.now() - 20000 - Math.random() * 8000;   // tell the ustaz's list soon, but so a whole class does not ask in the same second
                this.heard = true;
                packets = quiet = 0;
                if (this.state === 'connecting') this.state = 'playing';
                this.onScreen();
            } catch (e) {
                if (mine !== attempt) return;
                if (e.reason === 'removed') return this.out();
                this.drop();
                rev = null;
                // Tried again by itself in a few seconds; the button tries at once.
                this.state = e.reason === 'off_air' || this.heard ? 'waiting' : 'failed';
            }
            this.loop();
        },
        unblock() {
            this.$refs.audio.play().then(() => { this.state = 'playing'; this.loop(); }).catch(() => {});
        },
        stop() {
            this.wanted = false;
            this.drop();
            this.state = 'idle';
            this.loop();
        },
        /** Removed by staff. The page keeps asking, so being let back in needs nothing from the listener. */
        out() {
            this.drop();
            rev = null;
            this.state = 'removed';
            this.loop();
        },
        finish() {
            this.drop();
            this.wanted = false;
            this.state = 'ended';
        },
        drop() {
            attempt++;
            pc?.close();
            pc = null;
            if (this.$refs.audio) this.$refs.audio.srcObject = null;
        },
        onScreen() {   // the phone's lock screen shows the class name
            if ('mediaSession' in navigator) navigator.mediaSession.metadata = new MediaMetadata({ title: cfg.title, artist: cfg.artist });
        },
    };
};

/** The ustaz's page. off → asking (microphone) → connecting → live ⇄ reconnecting; stopped = another device or class over. */
export const liveStudio = (cfg) => {
    let pc = null;
    let mic = null;
    let key = null;
    let context = null;
    let analyser = null;
    let lock = null;
    let locking = false;
    let beats = null;
    let retry = null;
    let heardAt = 0;
    let since = 0;
    let recorder = null;
    let draw = null;
    const skew = cfg.now - Date.now();   // the class ends by the server's clock

    return {
        state: 'off',
        problem: null,   // denied | nomic | unsupported | service | busy | taken | closed
        muted: false,
        level: 0,
        silent: false,
        time: clock(0),
        recording: false,
        recordFailed: false,
        oddFormat: cfg.record && !recordsAac(),   // records, but not in the format every phone plays
        ends: cfg.ends,     // planned end (ms), null = no fixed length
        sharp: cfg.sharp,   // over at that minute
        left: null,         // whole minutes until then; 0 or less = running over
        capLeft: null,      // minutes until the longest a class may last
        extending: false,
        awake: true,        // false = this device would not promise to keep its screen on

        init() {
            window.addEventListener('beforeunload', (e) => { if (this.on) e.preventDefault(); });
            window.addEventListener('pagehide', () => this.off());
            document.addEventListener('visibilitychange', () => document.hidden || !this.on || this.stayAwake());
            draw = wave(this.$refs.wave);
            setInterval(() => this.meter(), 120);
            this.watchTime();
            setInterval(() => this.watchTime(), 1000);
        },
        get on() { return ['live', 'reconnecting'].includes(this.state); },
        get busy() { return ['asking', 'connecting'].includes(this.state); },

        async start(takeOver = false) {
            this.problem = null;
            if (!navigator.mediaDevices?.getUserMedia || !window.RTCPeerConnection) return this.fail('unsupported');
            this.state = 'asking';
            try {
                mic ??= await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 } });
            } catch (e) {
                return this.fail(e.name === 'NotFoundError' ? 'nomic' : 'denied');
            }
            this.stayAwake();
            mic.getAudioTracks()[0].addEventListener('ended', () => this.fail('nomic'));
            this.listenToMic();
            this.state = 'connecting';
            try {
                await this.connect(takeOver);
            } catch (e) {
                return this.fail(['busy', 'closed'].includes(e.reason) ? e.reason : 'service');
            }
            since = Date.now();
            heardAt = Date.now();
            this.startRecording();
        },
        async connect(takeOver) {
            pc?.close();
            const peer = pc = newPeer();
            const line = peer.addTransceiver(mic.getAudioTracks()[0], { direction: 'sendonly', sendEncodings: [{ maxBitrate: 48000 }] });
            await peer.setLocalDescription(await peer.createOffer());
            await gathered(peer);
            const made = await send('POST', cfg.startUrl, { sdp: peer.localDescription.sdp, mid: line.mid, key, take_over: takeOver });
            key = made.key;
            await peer.setRemoteDescription({ type: 'answer', sdp: made.sdp });
            await connected(peer);
            if (peer !== pc) return;
            await send('POST', cfg.beatUrl, { key });   // from here on listeners can come in
            this.state = 'live';
            clearInterval(beats);
            beats = setInterval(() => this.beat(), 20000);
            peer.addEventListener('connectionstatechange', () => {
                if (peer !== pc) return;
                if (peer.connectionState === 'failed') this.reconnect();
                if (peer.connectionState === 'disconnected') setTimeout(() => peer === pc && peer.connectionState === 'disconnected' && this.reconnect(), 4000);
            });
        },
        /** The internet dropped: keep the microphone and try until it is back. */
        reconnect() {
            if (!this.on) return;
            this.state = 'reconnecting';
            clearTimeout(retry);
            retry = setTimeout(async () => {
                try { await this.connect(false); } catch (e) {
                    if (e.reason === 'busy') return this.fail('taken');
                    if (e.reason === 'closed') return this.over();
                    this.reconnect();
                }
            }, 2000);
        },
        async beat() {
            try { this.timing(await send('POST', cfg.beatUrl, { key })); } catch (e) {
                if (e.status === 409) return e.reason === 'closed' ? this.over() : this.fail(e.reason);
            }
        },
        mute() {
            this.muted = !this.muted;
            mic.getAudioTracks()[0].enabled = !this.muted;   // silence is still sent, so the connection stays
            heardAt = Date.now();
        },
        fail(problem) {
            this.problem = problem;
            const written = this.stopRecording();
            this.off();
            this.state = 'off';
            // The class goes on elsewhere: this device asks about its own part now.
            if (problem === 'taken') Promise.resolve(written).then(() => window.dispatchEvent(new Event('live-recording-check')));
        },
        off() {
            if (key && this.on && !['taken', 'closed'].includes(this.problem)) {
                fetch(cfg.beatUrl, { method: 'POST', keepalive: true, credentials: 'same-origin', body: JSON.stringify({ key, off: true }),
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } }).catch(() => {});
            }
            clearInterval(beats);
            clearTimeout(retry);
            this.stopRecording();
            pc?.close();
            mic?.getTracks().forEach((t) => t.stop());
            context?.close();
            lock?.release().catch(() => {});
            pc = mic = context = analyser = lock = null;
            this.awake = true;
            this.level = 0;
            this.muted = this.silent = false;
        },
        /** Finish the class for everyone, after the site's own question (some apps block the browser's confirm()). The sound goes on until then. */
        end() {
            this.$dispatch('app-confirm', { message: cfg.endConfirm, action: async () => {
                await this.quit();
                this.$refs.end.submit();
            } });
        },
        /** The class closed by itself: show its finished page, which also asks about the recording. */
        async over() {
            if (!this.on) return;
            await this.quit();
            location.reload();
        },
        /** Off air, and the recording's last seconds safely written. */
        async quit() {
            const written = this.stopRecording();
            this.off();
            this.state = 'off';
            await written;
        },
        async startRecording() {
            if (!cfg.record || recorder) return;
            this.recordFailed = false;
            try {
                recorder = await record({ stream: mic, kbps: cfg.kbps, classId: cfg.classId, onTrouble: () => { this.recording = false; this.recordFailed = true; } });
                this.recording = true;
                if (!mic) this.stopRecording();   // stopped while it was starting
            } catch (e) {
                this.recordFailed = true;
            }
        },
        stopRecording() {
            const last = recorder;
            recorder = null;
            this.recording = false;
            return last?.stop();
        },
        timing(t) {
            this.ends = t.ends;
            this.sharp = t.sharp;
        },
        async extend() {
            this.extending = true;
            try { this.timing(await send('PUT', cfg.extendUrl)); } catch (e) { /* the button stays */ }
            this.extending = false;
        },
        async watchTime() {
            this.left = this.ends ? Math.ceil((this.ends - Date.now() - skew) / 60000) : null;
            if (this.on && !document.hidden && !lock) this.stayAwake();   // refused or taken back (battery saver): keep asking
            this.capLeft = Math.ceil((cfg.cap - Date.now() - skew) / 60000);
            if (this.on && Date.now() + skew > cfg.cap) return this.over();   // also without internet: a forgotten page stops
            if (this.on && this.sharp && this.ends && Date.now() + skew > this.ends) {
                await this.beat();   // someone may just have given it more time
                if (this.on && this.sharp && this.ends && Date.now() + skew > this.ends + 1000) this.over();
            }
        },
        digits(n) { return document.documentElement.lang.startsWith('en') ? String(n) : String(n).replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]); },
        listenToMic() {
            context?.close();
            context = new AudioContext();
            analyser = context.createAnalyser();
            analyser.fftSize = 512;
            context.createMediaStreamSource(mic).connect(analyser);
        },
        meter() {
            if (!analyser) return;
            const data = new Uint8Array(analyser.fftSize);
            analyser.getByteTimeDomainData(data);
            const loud = Math.sqrt(data.reduce((sum, v) => sum + ((v - 128) / 128) ** 2, 0) / data.length);
            this.level = Math.round(draw(this.muted ? 0 : loudness(loud)) * 100);
            if (loud > 0.008) heardAt = Date.now();
            this.silent = this.state === 'live' && !this.muted && Date.now() - heardAt > 10000;
            if (this.on) this.time = clock(Math.floor((Date.now() - since) / 1000));
        },
        /** Keep the screen on while speaking: many phones stop the microphone of a web page once the screen is off. */
        async stayAwake() {
            if (locking || lock || document.hidden) return;
            locking = true;
            try {
                const got = await navigator.wakeLock.request('screen');
                if (mic) {
                    lock = got;
                    got.addEventListener('release', () => { if (lock === got) lock = null; });
                } else got.release();   // the class ended meanwhile
                this.awake = true;
            } catch (e) {
                this.awake = !mic || document.hidden;
            }
            locking = false;
        },
    };
};

/** Who is in the class, on the ustaz's page: a fresh list every few seconds while the page is in view. */
export const livePeople = (cfg) => ({
    here: cfg.people.here,
    removed: cfg.people.removed,
    busy: null,
    failed: false,

    init() {
        setInterval(() => document.hidden || this.busy || this.refresh(), 5000);
        document.addEventListener('visibilitychange', () => document.hidden || this.refresh());
    },
    num(n) { return document.documentElement.lang.startsWith('en') ? String(n) : String(n).replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]); },
    get listening() { return this.here.filter((p) => p.listening).length; },
    show(people) {
        this.here = people.here;
        this.removed = people.removed;
    },
    async refresh() {
        try {
            const people = await send('GET', cfg.url);
            if (!this.busy) this.show(people);
        } catch (e) { /* the next one */ }
    },
    remove(p) {
        this.$dispatch('app-confirm', { message: cfg.confirm.replace(':name', p.name), action: () => this.change(p, true) });
    },
    async change(p, removed) {
        this.busy = p.id;
        this.failed = false;
        try { this.show(await send('PUT', `${cfg.url}/${p.id}`, { removed })); } catch (e) { this.failed = true; }
        this.busy = null;
    },
});
