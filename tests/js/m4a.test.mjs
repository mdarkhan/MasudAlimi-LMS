import assert from 'node:assert/strict';
import test from 'node:test';
import { buildM4a, joinable, readFragments } from '../../resources/js/m4a.js';

const n32 = (...n) => n.flatMap((x) => [(x >>> 24) & 255, (x >>> 16) & 255, (x >>> 8) & 255, x & 255]);
const box = (type, ...body) => { const b = body.flat(); return [...n32(b.length + 8), ...[...type].map((c) => c.charCodeAt(0)), ...b]; };

const stsd = (config = 1) => box('stsd', n32(0, 1), box('mp4a', [config, 2, 3]));
const head = (scale = 48000, config = 1) => [
    ...box('ftyp', n32(0)),
    ...box('moov', box('mvhd', n32(0)), box('trak', box('mdia', box('mdhd', n32(0, 0, 0, scale, 0, 0)), box('minf', box('stbl', stsd(config))))), box('mvex', box('trex', n32(0, 1, 1, 1024, 0, 0)))),
];
/** A fragment whose sizes are listed; durations come from the default unless given. */
const fragment = (sounds, durations = null) => {
    const make = (offset) => box('moof', box('mfhd', n32(0, 1)), box('traf', box('tfhd', n32(0x020000, 1)), box('tfdt', n32(0, 0)),
        box('trun', n32(durations ? 0x301 : 0x201, sounds.length, offset), sounds.flatMap((s, i) => (durations ? n32(durations[i], s.length) : n32(s.length))))));
    return [...make(make(0).length + 8), ...box('mdat', sounds.flat())];
};
const bytes = (...parts) => Uint8Array.from(parts.flat());
const whole = (made) => Uint8Array.from(made.parts.flatMap((p) => [...p]));

test('fragments of two recordings become one file with the exact length and every sound in order', () => {
    const a = readFragments(bytes(head(), fragment([[1, 1], [2]]), fragment([[3, 3, 3]])));
    const b = readFragments(bytes(head(), fragment([[4], [5, 5]], [1024, 512])));
    assert.ok(joinable(a, b));
    const made = buildM4a([a, b]);
    assert.equal(made.seconds, (4 * 1024 + 512) / 48000);
    const out = whole(made);
    assert.deepEqual([...out.slice(-9)], [1, 1, 2, 3, 3, 3, 4, 5, 5]);
    // stco points at the first sound
    const at = Buffer.from(out).indexOf('stco');
    assert.equal(new DataView(out.buffer).getUint32(at + 12), out.length - 9);
});

test('a last fragment cut off by a crash is left out, the rest is kept', () => {
    const full = bytes(head(), fragment([[1], [2]]), fragment([[3], [4, 4, 4]]));
    const r = readFragments(full.subarray(0, full.length - 2));
    assert.deepEqual(r.sizes, [1, 1]);
});

test('different formats are not joined, and other files are refused', () => {
    const a = readFragments(bytes(head(), fragment([[1]])));
    assert.equal(joinable(a, readFragments(bytes(head(44100), fragment([[1]])))), false);
    const other = readFragments(bytes(head(48000, 9), fragment([[1]])));
    assert.equal(joinable(a, other), false);
    assert.throws(() => buildM4a([a, other]));
    assert.throws(() => readFragments(Uint8Array.from([0x1a, 0x45, 0xdf, 0xa3, 0, 0, 0, 0, 1])));
    assert.throws(() => readFragments(bytes(head())));
});

test('chunk tables stay right for a long class', () => {
    const r = readFragments(bytes(head(), fragment(Array.from({ length: 130 }, (_, i) => [i]))));
    const out = whole(buildM4a([r]));
    const v = new DataView(out.buffer);
    const buf = Buffer.from(out);
    const stsc = buf.indexOf('stsc') + 8;
    assert.deepEqual([1, 2, 3, 4, 5, 6].map((i) => v.getUint32(stsc + i * 4)), [1, 50, 1, 3, 30, 1]);
    const stco = buf.indexOf('stco') + 8;
    assert.equal(v.getUint32(stco), 3);
    assert.equal(out[v.getUint32(stco + 8)], 50);
    assert.equal(out[v.getUint32(stco + 12)], 100);
});
