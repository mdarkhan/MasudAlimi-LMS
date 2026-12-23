// Browsers write a recording as many small MP4 fragments, without its length. This turns the fragments (of one or more
// recordings made in the same format) into one ordinary .m4a: exact length, quick seeking, plays everywhere. The sound
// itself is copied untouched. Pure functions, tested by `npm test`.

const text = (b, at) => String.fromCharCode(b[at], b[at + 1], b[at + 2], b[at + 3]);
const u32 = (b, at) => ((b[at] << 24) | (b[at + 1] << 16) | (b[at + 2] << 8) | b[at + 3]) >>> 0;

/** The boxes between two offsets: [{type, start, body, end}] */
const boxes = (b, from, to) => {
    const out = [];
    for (let at = from; at + 8 <= to;) {
        let size = u32(b, at);
        let head = 8;
        if (size === 1) { size = u32(b, at + 8) * 2 ** 32 + u32(b, at + 12); head = 16; }
        if (size === 0) size = to - at;
        if (size < head || at + size > to) break;   // a fragment cut off when the browser died: leave it out
        out.push({ type: text(b, at + 4), start: at, body: at + head, end: at + size });
        at += size;
    }
    return out;
};
const find = (b, box, ...path) => path.reduce((at, type) => at && boxes(b, at.body, at.end).find((x) => x.type === type), box);

/** One recording: its sound description, clock, and every sample's length and size. Throws if it is not fragmented MP4 audio. */
export const readFragments = (b) => {
    const top = boxes(b, 0, b.length);
    const moov = top.find((x) => x.type === 'moov');
    const trak = moov && find(b, moov, 'trak');
    const mdhd = trak && find(b, trak, 'mdia', 'mdhd');
    const stsd = trak && find(b, trak, 'mdia', 'minf', 'stbl', 'stsd');
    const trex = moov && find(b, moov, 'mvex', 'trex');
    if (!mdhd || !stsd || !trex) throw new Error('not fragmented mp4');

    const scale = u32(b, mdhd.body + (b[mdhd.body] === 1 ? 20 : 12));
    const base = { duration: u32(b, trex.body + 12), size: u32(b, trex.body + 16) };
    const durations = [];
    const sizes = [];
    const data = [];

    for (const moof of top.filter((x) => x.type === 'moof')) {
        const traf = find(b, moof, 'traf');
        const tfhd = traf && find(b, traf, 'tfhd');
        if (!tfhd) continue;
        const flags = u32(b, tfhd.body) & 0xffffff;
        let at = tfhd.body + 8;
        let origin = moof.start;
        let { duration, size } = base;
        if (flags & 0x1) { origin = u32(b, at) * 2 ** 32 + u32(b, at + 4); at += 8; }
        if (flags & 0x2) at += 4;
        if (flags & 0x8) { duration = u32(b, at); at += 4; }
        if (flags & 0x10) size = u32(b, at);

        let next = null;
        for (const trun of boxes(b, traf.body, traf.end).filter((x) => x.type === 'trun')) {
            const f = u32(b, trun.body) & 0xffffff;
            const count = u32(b, trun.body + 4);
            let p = trun.body + 8;
            let from = next ?? origin;
            if (f & 0x1) { from = origin + (u32(b, p) | 0); p += 4; }
            if (f & 0x4) p += 4;
            const d = [];
            const s = [];
            for (let i = 0; i < count; i++) {
                d.push(f & 0x100 ? u32(b, p) : duration); if (f & 0x100) p += 4;
                s.push(f & 0x200 ? u32(b, p) : size); if (f & 0x200) p += 4;
                if (f & 0x400) p += 4;
                if (f & 0x800) p += 4;
            }
            next = from + s.reduce((sum, n) => sum + n, 0);
            if (next > b.length) break;   // its sound never arrived
            for (let i = 0; i < count; i++) { durations.push(d[i]); sizes.push(s[i]); }
            data.push(b.subarray(from, next));
        }
    }
    if (!sizes.length) throw new Error('no sound');
    return { stsd: b.subarray(stsd.start, stsd.end), scale, durations, sizes, data };
};

const be32 = (...n) => { const out = new Uint8Array(n.length * 4); const v = new DataView(out.buffer); n.forEach((x, i) => v.setUint32(i * 4, x)); return out; };
const join = (parts) => { const out = new Uint8Array(parts.reduce((n, p) => n + p.length, 0)); let at = 0; for (const p of parts) { out.set(p, at); at += p.length; } return out; };
const box = (type, ...parts) => { const body = join(parts); return join([be32(body.length + 8), Uint8Array.from(type, (c) => c.charCodeAt(0)), body]); };
const MATRIX = be32(0x10000, 0, 0, 0, 0x10000, 0, 0, 0, 0x40000000);
const PER_CHUNK = 50;   // about a second of sound per chunk, so players seek quickly

const same = (a, b) => a.length === b.length && a.every((x, i) => x === b[i]);
export const joinable = (a, b) => a.scale === b.scale && same(a.stsd, b.stsd);

/** @returns {{parts: Uint8Array[], seconds: number}} the file in pieces, for a Blob */
export const buildM4a = (recordings) => {
    const { stsd, scale } = recordings[0];
    if (!recordings.every((r) => joinable(recordings[0], r))) throw new Error('different formats');
    const durations = recordings.flatMap((r) => r.durations);
    const sizes = recordings.flatMap((r) => r.sizes);
    const data = recordings.flatMap((r) => r.data);
    const total = durations.reduce((n, d) => n + d, 0);
    const bytes = sizes.reduce((n, s) => n + s, 0);
    if (bytes > 0xf0000000) throw new Error('too long');
    const ms = Math.round((total / scale) * 1000);

    const runs = [];
    for (const d of durations) { if (runs.length && runs[runs.length - 1][1] === d) runs[runs.length - 1][0]++; else runs.push([1, d]); }
    const chunks = Math.ceil(sizes.length / PER_CHUNK);
    const rest = sizes.length % PER_CHUNK;
    const perChunk = rest && chunks > 1 ? [[1, PER_CHUNK, 1], [chunks, rest, 1]] : [[1, rest || PER_CHUNK, 1]];
    const offsets = (start) => { const out = []; let at = start; sizes.forEach((s, i) => { if (i % PER_CHUNK === 0) out.push(at); at += s; }); return out; };

    const ftyp = box('ftyp', Uint8Array.from('M4A \0\0\0\0M4A mp42isom', (c) => c.charCodeAt(0)));
    const moov = (start) => box('moov',
        box('mvhd', be32(0, 0, 0, 1000, ms, 0x10000, 0x01000000, 0, 0), MATRIX, be32(0, 0, 0, 0, 0, 0, 2)),
        box('trak',
            box('tkhd', be32(7, 0, 0, 1, 0, ms, 0, 0, 0, 0x01000000), MATRIX, be32(0, 0)),
            box('mdia',
                box('mdhd', be32(0, 0, 0, scale, total, 0x55c40000)),
                box('hdlr', be32(0, 0, 0x736f756e, 0, 0, 0), new Uint8Array(1)),
                box('minf',
                    box('smhd', be32(0, 0)),
                    box('dinf', box('dref', be32(0, 1), box('url ', be32(1)))),
                    box('stbl', stsd,
                        box('stts', be32(0, runs.length), numbers(runs.flat())),
                        box('stsc', be32(0, perChunk.length, ...perChunk.flat())),
                        box('stsz', be32(0, 0, sizes.length), numbers(sizes)),
                        box('stco', be32(0, chunks), numbers(offsets(start))))))));
    const head = ftyp.length + moov(0).length + 8;
    return { parts: [ftyp, moov(head), be32(bytes + 8), Uint8Array.from('mdat', (c) => c.charCodeAt(0)), ...data], seconds: total / scale };
};

/** A long list of numbers (a two-hour class has over 300,000 sounds) without spreading it into arguments. */
function numbers(list) {
    const out = new Uint8Array(list.length * 4);
    const v = new DataView(out.buffer);
    list.forEach((n, i) => v.setUint32(i * 4, n));
    return out;
}
