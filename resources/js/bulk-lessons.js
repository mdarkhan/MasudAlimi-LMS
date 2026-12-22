import Alpine from 'alpinejs';
import { bnDigits, fmtBytes, fmtTime, putFile, readDuration } from './audio';
import { classTitle, latinDigits, parseName } from './lesson-names';

/*
 * Many classes at once: files + YouTube links → a list to check → two uploads side by side. Each class is saved the
 * moment its own recording has arrived, so stopping, a failure or a closed tab never costs the finished ones.
 */
const PARALLEL = 2;

Alpine.data('bulkLessons', (cfg) => {
    const files = new Map();   // row key → File, outside Alpine: a proxied File cannot be sent
    const running = new Map(); // row key → XMLHttpRequest
    let nextKey = 1;

    const post = async (url, body) => {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
            body: JSON.stringify(body ?? {}),
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok) return data;
        const first = Object.values(data?.errors ?? {})[0]?.[0];
        throw new Error(first || ([401, 419].includes(res.status) ? cfg.t.session : cfg.t.failed));
    };
    /** The message to show: ours, or "offline" when fetch itself could not reach the server. */
    const reason = (e) => (e instanceof TypeError ? cfg.t.offline : e.message);

    return {
        courses: cfg.courses,
        courseId: cfg.selected ? String(cfg.selected) : '',
        prefix: '',
        rows: [],
        links: '',
        notice: '',
        dragging: false,
        reading: false,
        fetching: false,
        running: false,
        stopping: false,
        publish: false,
        free: cfg.free,

        init() {
            this.prefix = this.course?.prefix ?? '';
            window.addEventListener('beforeunload', (e) => {
                if (this.running || this.reading) { e.preventDefault(); e.returnValue = ''; }
            });
        },

        get course() { return this.courses.find((c) => String(c.id) === this.courseId) ?? null; },
        get open() { return this.rows.filter((r) => r.state !== 'done'); },
        get active() { return this.open.filter((r) => r.action !== 'skip'); },
        get done() { return this.rows.filter((r) => r.state === 'done'); },
        get drafts() { return this.done.filter((r) => r.created && !r.published).map((r) => r.lesson); },
        get failed() { return this.open.filter((r) => r.state === 'error'); },
        get started() { return this.running || this.done.length > 0; },
        get bytes() { return this.active.reduce((n, r) => n + (r.audio && !r.mediaId ? r.audio.size : 0), 0); },
        get noSpace() { return this.bytes > this.free; },
        get blocked() { return this.active.some((r) => this.problem(r)); },
        get canStart() { return !this.running && !this.reading && !this.fetching && this.course && this.active.length > 0 && !this.blocked && !this.noSpace; },
        get overall() {
            const all = [...this.done, ...this.active];
            const size = (r) => (r.audio ? r.audio.size : 1);
            const total = all.reduce((n, r) => n + size(r), 0);
            return total ? Math.round(all.reduce((n, r) => n + size(r) * (r.state === 'done' ? 1 : r.progress / 100), 0) / total * 100) : 0;
        },

        t: cfg.t,
        digits: bnDigits,
        bytesLabel: (n) => bnDigits(fmtBytes(n)),
        timeLabel: (s) => bnDigits(fmtTime(s)),
        fill: (text, vars) => Object.entries(vars).reduce((s, [k, v]) => s.replace(`:${k}`, bnDigits(v)), text),
        example() { return classTitle(this.prefix || '…', this.nextFree(), ''); },

        /* ---------------------------------------------------------------- list */

        chooseCourse() {
            this.prefix = this.course?.prefix ?? '';
            this.rows.forEach((r) => { if (r.guess) r.num = null; });
            this.arrange();
        },

        existing(row) { return row.num ? this.course?.lessons.find((l) => l.num === row.num) ?? null : null; },
        existingById(row) { return this.course?.lessons.find((l) => l.id === row.target) ?? null; },
        nextFree() {
            return Math.max(0, ...(this.course?.lessons ?? []).map((l) => l.num ?? 0), ...this.rows.map((r) => r.num ?? 0)) + 1;
        },

        /** Give numberless rows the next numbers (oldest first), then names, what each row will do, and the order. */
        arrange() {
            const loose = this.open.filter((r) => !r.num)
                .sort((a, b) => (a.date ?? '9').localeCompare(b.date ?? '9') || a.name.localeCompare(b.name, undefined, { numeric: true }));
            if (this.course) loose.forEach((r) => { r.num = this.nextFree(); r.guess = true; });
            this.open.forEach((r) => this.settle(r));
            this.rows.sort((a, b) => (a.num ?? 9999) - (b.num ?? 9999) || a.key - b.key);
        },

        settle(row) {
            if (!row.titleEdited) row.title = row.num ? classTitle(this.prefix, row.num, row.topic) : row.topic;
            const old = this.existing(row);
            if (row.target === (old?.id ?? null)) return;   // still the same class: keep the admin's choice
            row.target = old?.id ?? null;
            // Already has what we bring (own storage / a video): leave it alone unless the admin says otherwise.
            row.action = !old ? 'create' : ((row.audio ? old.uploaded : old.video) ? 'skip' : 'attach');
        },

        setNumber(row, value) {
            const n = parseInt(latinDigits(value).replace(/\D/g, ''), 10);
            row.num = n >= 1 && n <= 999 ? n : null;
            row.guess = false;
            this.settle(row);
        },
        setTitle(row, value) { row.title = value; row.titleEdited = value.trim() !== ''; if (!row.titleEdited) this.settle(row); },

        problem(row) {
            if (row.action === 'skip' || row.state === 'done') return '';
            if (!row.num || (row.action === 'create' && !row.title.trim())) return cfg.t.need;
            return this.active.some((r) => r !== row && r.num === row.num) ? cfg.t.dup : '';
        },
        notes(row) {
            const old = this.existingById(row), out = [];
            if (row.guess) out.push(cfg.t.guess);
            if (old) out.push(cfg.t.exists.replace(':title', old.title));
            if (old && row.action === 'attach' && row.audio && old.audio) out.push(cfg.t.replaceAudio);
            if (old && row.action === 'attach' && row.video && old.video) out.push(cfg.t.replaceVideo);
            if (row.video && !row.video.title) out.push(cfg.t.noTitle);
            return out.join(' ');
        },

        /** A recording and a video of the same class share one row. */
        add(name, part) {
            const c = this.course;
            const found = parseName(name, c ? [c.prefix, c.title, c.slug, this.prefix] : [this.prefix]);
            const kind = part.audio ? 'audio' : 'video';
            const mate = found.number && this.open.find((r) => r.num === found.number && !r.guess && !r[kind] && r.state === 'ready');
            if (mate) {
                mate[kind] = part[kind];
                mate.date ??= found.date;
                mate.topic ||= found.topic;
                mate.target = undefined;
                return mate.key;
            }
            const key = nextKey++;
            this.rows.push({
                key, name, num: found.number, guess: false, topic: found.topic, title: '', titleEdited: false, date: found.date,
                audio: null, video: null, ...part, action: 'create', target: undefined,
                state: 'ready', progress: 0, error: '', mediaId: null, lesson: null, created: false, published: false, url: '',
            });
            return key;
        },

        drop(e) { this.dragging = false; this.addFiles([...(e.dataTransfer?.files ?? [])]); },
        picked(e) { const list = [...e.target.files]; e.target.value = ''; this.addFiles(list); },

        async addFiles(list) {
            if (!this.course || !list.length || this.reading) return;
            this.reading = true;
            const skipped = [];
            const seen = new Set([...files.values()].map((f) => `${f.name}|${f.size}|${f.lastModified}`));
            for (const file of list) {
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                const id = `${file.name}|${file.size}|${file.lastModified}`;
                if (!cfg.types.includes(ext)) { skipped.push(`${file.name} — ${cfg.t.badType}`); continue; }
                if (file.size > cfg.maxBytes) { skipped.push(`${file.name} — ${cfg.t.tooBig}`); continue; }
                if (!file.size || seen.has(id)) continue;
                seen.add(id);
                const seconds = await readDuration(file);
                files.set(this.add(file.name, { audio: { name: file.name, size: file.size, seconds } }), file);
            }
            this.notice = skipped.length ? cfg.t.skipped.replace(':files', skipped.join(' · ')) : '';
            this.arrange();
            this.reading = false;
        },

        async addLinks() {
            const links = [...new Set(this.links.split(/\s+/).filter(Boolean))];
            if (!this.course || !links.length || this.fetching) return;
            if (links.length > 60) { this.notice = cfg.t.manyLinks; return; }
            this.fetching = true;
            this.notice = '';
            try {
                const { videos } = await post(cfg.youtubeUrl, { links });
                const bad = videos.filter((v) => !v.id).map((v) => v.link);
                const have = new Set(this.rows.map((r) => r.video?.id));
                videos.filter((v) => v.id && !have.has(v.id)).forEach((v) => {
                    have.add(v.id);
                    this.add(v.title ?? '', { video: v });
                });
                this.links = bad.join('\n');
                if (bad.length) this.notice = cfg.t.badLinks.replace(':links', bad.join(', '));
                this.arrange();
            } catch (e) {
                this.notice = reason(e);
            }
            this.fetching = false;
        },

        remove(row) {
            this.discard(row);
            files.delete(row.key);
            this.rows = this.rows.filter((r) => r.key !== row.key);
        },
        clear() { this.open.forEach((r) => this.remove(r)); },

        /* -------------------------------------------------------------- upload */

        async start() {
            if (!this.canStart) return;
            this.running = true;
            this.stopping = false;
            let lock = null;
            try { lock = await navigator.wakeLock?.request('screen'); } catch { /* the screen may sleep */ }

            const queue = this.active.map((r) => r.key);
            this.active.forEach((r) => { r.state = 'waiting'; r.error = ''; r.progress = 0; });
            await Promise.all(Array.from({ length: PARALLEL }, async () => {
                while (queue.length && !this.stopping) {
                    const key = queue.shift();
                    await this.send(this.rows.find((r) => r.key === key));
                }
            }));
            this.open.forEach((r) => { if (r.state === 'waiting') r.state = 'ready'; });

            lock?.release().catch(() => {});
            this.running = false;
        },

        async send(row) {
            try {
                if (row.audio && !row.mediaId) {
                    row.state = 'uploading';
                    const file = files.get(row.key);
                    const signed = await post(cfg.beginUrl, { name: file.name, size: file.size, duration: row.audio.seconds });
                    row.pending = signed.id;
                    if (this.stopping) { this.discard(row); row.state = 'ready'; return; }
                    const ok = await putFile(signed, file, (e) => { row.progress = Math.min(99, Math.round(e.loaded / e.total * 100)); },
                        (xhr) => running.set(row.key, xhr));
                    running.delete(row.key);
                    if (ok !== true) {
                        this.discard(row);
                        row.progress = 0;
                        if (ok === null) { row.state = 'ready'; return; }
                        throw new Error(cfg.corsOk ? cfg.t.failed : cfg.t.cors);
                    }
                    await post(cfg.completeUrl.replace('__ID__', signed.id));
                    row.mediaId = signed.id;
                    row.pending = null;
                    this.free -= file.size;
                }

                row.state = 'saving';
                const saved = await post(cfg.saveUrl, {
                    course_id: this.course.id, action: row.action, lesson_id: row.action === 'attach' ? row.target : null,
                    number: row.num, title: row.title.trim(), held_on: row.date || null,
                    audio_file_id: row.mediaId, video_url: row.video?.link ?? null, publish: this.publish,
                    known: Object.fromEntries(this.done.map((r) => [r.lesson, r.num])),
                });
                Object.assign(row, { state: 'done', progress: 100, lesson: saved.id, title: saved.title, url: saved.edit_url,
                    created: row.action === 'create', published: saved.published });
                files.delete(row.key);
                const old = this.course.lessons.find((l) => l.id === saved.id);
                if (old) Object.assign(old, { audio: old.audio || !!row.audio, uploaded: old.uploaded || !!row.audio, video: old.video || !!row.video });
                else this.course.lessons.push({ id: saved.id, num: row.num, title: saved.title, uploaded: !!row.audio, audio: !!row.audio, video: !!row.video });
            } catch (e) {
                running.delete(row.key);
                if (row.pending) this.discard(row);
                row.state = 'error';
                row.error = reason(e);
            }
        },

        stop() {
            this.stopping = true;
            running.forEach((xhr) => xhr.abort());
        },

        /** Free an upload that no class uses. */
        discard(row) {
            const id = row.pending || (row.state !== 'done' && row.mediaId);
            if (!id) return;
            fetch(cfg.cancelUrl.replace('__ID__', id), { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf } }).catch(() => {});
            row.pending = null;
            row.mediaId = null;
        },
    };
});
