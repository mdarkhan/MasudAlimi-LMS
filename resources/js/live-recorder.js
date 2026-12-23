// Recording a live audio class in the ustaz's own browser (owner 2026-12-24). Cloudflare keeps nothing, so the microphone
// is also written to this device (IndexedDB) every few seconds: a crash or an empty battery loses seconds, not the class.
// After the class the pieces become one file, which goes straight to the lesson-audio storage; only then is the copy removed.
import { putFile, readDuration } from './audio';
import { buildM4a, joinable, readFragments } from './m4a';

const PIECE_MS = 4000;
const KEEP_DAYS = 30;

// AAC first: every phone plays it. Opus-in-MP4, WebM and Ogg are for browsers that cannot write AAC.
const FORMATS = ['audio/mp4;codecs=mp4a.40.2', 'audio/mp4;codecs=opus', 'audio/mp4', 'audio/webm;codecs=opus', 'audio/ogg;codecs=opus'];
/** Can this browser record in the format every device plays? */
export const recordsAac = () => !!window.MediaRecorder && MediaRecorder.isTypeSupported(FORMATS[0]);
const extension = (mime) => (mime.includes('mp4') ? 'm4a' : mime.includes('ogg') ? 'ogg' : 'webm');

const done = (request) => new Promise((ok, fail) => { request.onsuccess = () => ok(request.result); request.onerror = () => fail(request.error); });
let opening = null;
const db = () => opening ??= new Promise((ok, fail) => {
    const r = indexedDB.open('live-recordings', 1);
    r.onupgradeneeded = () => {
        r.result.createObjectStore('takes', { keyPath: 'id', autoIncrement: true });
        r.result.createObjectStore('pieces', { autoIncrement: true }).createIndex('take', 'take');
    };
    r.onsuccess = () => ok(r.result);
    r.onerror = () => { opening = null; fail(r.error); };
});
const store = async (name, mode = 'readonly') => (await db()).transaction(name, mode).objectStore(name);

const remove = async (takes) => {
    const tx = (await db()).transaction(['takes', 'pieces'], 'readwrite');
    for (const take of takes) {
        tx.objectStore('takes').delete(take.id);
        const cursor = tx.objectStore('pieces').index('take').openCursor(take.id);
        cursor.onsuccess = () => { if (cursor.result) { cursor.result.delete(); cursor.result.continue(); } };
    }
    return new Promise((ok, fail) => { tx.oncomplete = ok; tx.onerror = tx.onabort = () => fail(tx.error); });
};

/** Start writing. onTrouble() = it is no longer being recorded; the live class itself goes on. */
export const record = async ({ stream, kbps, classId, onTrouble }) => {
    const mimeType = window.MediaRecorder && FORMATS.find((m) => MediaRecorder.isTypeSupported(m));
    if (!mimeType) throw new Error('unsupported');
    navigator.storage?.persist?.().catch(() => {});   // ask the browser not to clear it when space runs low

    const recorder = new MediaRecorder(stream, { mimeType, audioBitsPerSecond: kbps * 1000 });
    const take = { classId, mime: recorder.mimeType || mimeType, started: Date.now() };
    take.id = await done((await store('takes', 'readwrite')).add(take));

    let writing = Promise.resolve();
    let broken = false;
    const trouble = () => { if (!broken) { broken = true; onTrouble(); } };
    recorder.ondataavailable = (e) => {
        if (!e.data.size || broken) return;
        const until = Date.now();
        writing = writing.then(async () => {
            const bytes = await e.data.arrayBuffer();   // older Safari cannot keep Blobs in IndexedDB
            await done((await store('pieces', 'readwrite')).add({ take: take.id, until, bytes }));
        }).catch(trouble);
    };
    recorder.onerror = trouble;
    const stopped = new Promise((ok) => { recorder.onstop = ok; });
    recorder.start(PIECE_MS);

    return {
        /** Resolves once the last piece is safely on this device. */
        async stop() {
            if (recorder.state !== 'inactive') recorder.stop();
            await Promise.race([stopped, new Promise((ok) => setTimeout(ok, 3000))]);
            await writing;
        },
    };
};

/** What this device still holds of a class, oldest first. */
export const pending = async (classId) => {
    if (!window.indexedDB) return [];
    const all = await done((await store('takes')).getAll());
    const old = all.filter((t) => t.started < Date.now() - KEEP_DAYS * 86400000);
    if (old.length) await remove(old);
    return all.filter((t) => t.classId === classId && !old.includes(t));
};

/** The takes as finished files: those of one format joined into one, anything else as it is. */
export const files = async (takes) => {
    const out = [];
    for (const take of takes) {
        const pieces = await done((await store('pieces')).index('take').getAll(take.id));
        if (!pieces.length) { await remove([take]); continue; }
        const blob = new Blob(pieces.map((p) => p.bytes), { type: take.mime });
        let read = null;
        if (take.mime.includes('mp4')) {
            try { read = readFragments(new Uint8Array(await blob.arrayBuffer())); } catch (e) { /* kept as recorded */ }
        }
        const last = out[out.length - 1];
        if (read && last?.reads && joinable(last.reads[0], read)) {
            last.reads.push(read);
            last.takes.push(take);
        } else {
            out.push({ takes: [take], reads: read && [read], blob, wall: (pieces[pieces.length - 1].until - take.started) / 1000 });
        }
    }
    return Promise.all(out.map(async (f) => {
        const type = extension(f.takes[0].mime);
        const made = f.reads && buildM4a(f.reads);
        const blob = made ? new Blob(made.parts, { type: 'audio/mp4' }) : f.blob;
        return { takes: f.takes, type, blob, started: f.takes[0].started, seconds: made?.seconds ?? await readDuration(blob) ?? f.wall };
    }));
};

const ask = async (method, url, body) => {
    const r = await fetch(url, { method, credentials: 'same-origin', body: body && JSON.stringify(body),
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
    const data = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : '');
    return data;
};

/** Send one file; its copy on this device goes only after the server has seen it in the storage. */
export const upload = async (file, urls, onProgress) => {
    const made = await ask('POST', urls.store, { type: file.type, size: file.blob.size, seconds: file.seconds, started: file.started });
    if (!await putFile(made, file.blob, (e) => onProgress(e.loaded, e.total), () => {})) {
        ask('DELETE', urls.cancel.replace('__ID__', made.id)).catch(() => {});
        throw new Error('');
    }
    await ask('POST', urls.complete.replace('__ID__', made.id));
    await remove(file.takes);
};

const digits = (s) => document.documentElement.lang.startsWith('en') ? s : s.replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
const length = (s) => [Math.floor(s / 3600), Math.floor(s / 60) % 60, Math.floor(s % 60)].filter((n, i) => i || n).map((n, i) => (i ? String(n).padStart(2, '0') : n)).join(':');

/** The card for what is still on this device. Nothing is sent until the ustaz says so; he may also discard it.
    idle | preparing | ask | sending | failed | discarded */
export const liveRecording = (cfg) => {
    let ready = [];
    return {
        state: 'idle',
        percent: 0,
        reason: '',
        size: '',

        init() {
            window.addEventListener('beforeunload', (e) => { if (this.busy) e.preventDefault(); });
            if (cfg.auto) this.check();
        },
        get busy() { return ['preparing', 'sending'].includes(this.state); },
        /** Is a recording waiting on this device? Then ask what to do with it. */
        async check() {
            if (this.busy) return;
            try {
                const takes = await pending(cfg.classId);
                if (!takes.length) return;
                this.state = 'preparing';
                ready = await files(takes);
                const seconds = ready.reduce((n, f) => n + f.seconds, 0);
                const mb = ready.reduce((n, f) => n + f.blob.size, 0) / 1024 ** 2;
                this.size = digits(`${length(seconds)} · ${mb < 10 ? mb.toFixed(1) : Math.round(mb)} MB`);
                this.state = ready.length ? 'ask' : 'idle';
            } catch (e) {
                this.state = 'failed';
                this.reason = e.message;
            }
        },
        /** Not wanted: gone from this device for good, after the site's own warning. */
        discard() {
            this.$dispatch('app-confirm', { message: cfg.discardConfirm, action: async () => {
                const run = async (lock) => {
                    if (!lock) return;   // another tab is sending it right now
                    try {
                        await remove(await pending(cfg.classId));
                        ready = [];
                        this.state = 'discarded';
                    } catch (e) {
                        this.state = 'failed';
                        this.reason = e.message;
                    }
                };
                return navigator.locks ? navigator.locks.request(`live-recording-${cfg.classId}`, { ifAvailable: true }, run) : run(true);
            } });
        },
        async send() {
            if (this.busy) return;
            const run = async (lock) => {
                if (!lock) return;   // another tab is already sending it
                try {
                    const takes = await pending(cfg.classId);
                    if (!takes.length) { this.state = 'idle'; return; }
                    this.state = 'preparing';
                    this.reason = '';
                    this.percent = 0;
                    ready = await files(takes);
                    const total = ready.reduce((n, f) => n + f.blob.size, 0);
                    let sent = 0;
                    this.state = 'sending';
                    for (const file of [...ready]) {
                        await upload(file, cfg, (loaded) => { this.percent = Math.min(99, Math.round(((sent + loaded) / total) * 100)); });
                        sent += file.blob.size;
                        ready = ready.filter((f) => f !== file);
                    }
                    this.state = 'idle';
                    location.reload();
                } catch (e) {
                    this.state = 'failed';
                    this.reason = e.message;
                }
            };
            return navigator.locks ? navigator.locks.request(`live-recording-${cfg.classId}`, { ifAvailable: true }, run) : run(true);
        },
        /** The upload does not work: let the ustaz keep the file. */
        async save() {
            if (!ready.length) ready = await files(await pending(cfg.classId));
            ready.forEach((f, i) => {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(f.blob);
                a.download = `${cfg.name}${ready.length > 1 ? `-${i + 1}` : ''}.${f.type}`;
                a.click();
                setTimeout(() => URL.revokeObjectURL(a.href), 60000);
            });
        },
    };
};
