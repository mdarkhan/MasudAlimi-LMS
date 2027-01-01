import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Recorder } from '../../resources/js/listen-tracker.js';

const play = (rec, from, to, step = 0.25) => { for (let t = from; t <= to + 1e-9; t += step) rec.tick(t); };

test('steady playing is one stretch', () => {
    const r = new Recorder();
    play(r, 0, 60);
    assert.deepEqual(r.take(), [[0, 60]]);
});

test('a seek to the end adds only what played after it', () => {
    const r = new Recorder();
    play(r, 0, 10);
    r.tick(590);            // dragged to the end
    play(r, 590.25, 600);
    assert.deepEqual(r.take(), [[0, 10], [590, 600]]);
});

test('a jump ahead by many seconds without a seek event still breaks the stretch', () => {
    const r = new Recorder();
    play(r, 0, 5);
    play(r, 30, 35);
    assert.deepEqual(r.take(), [[0, 5], [30, 35]]);
});

test('2x speed with one reading a second stays one stretch', () => {
    const r = new Recorder();
    play(r, 0, 20, 2);
    assert.deepEqual(r.take(), [[0, 20]]);
});

test('going back starts a new stretch (the server merges repeats)', () => {
    const r = new Recorder();
    play(r, 0, 20);
    play(r, 5, 10);
    assert.deepEqual(r.take(), [[0, 20], [5, 10]]);
});

test('take carries on from where it is, and nothing is sent twice', () => {
    const r = new Recorder();
    play(r, 0, 15);
    assert.deepEqual(r.take(), [[0, 15]]);
    play(r, 15.25, 30);
    assert.deepEqual(r.take(), [[15, 30]]);
    assert.deepEqual(r.take(), []);
});

test('pause closes a stretch and a lone reading counts for nothing', () => {
    const r = new Recorder();
    r.tick(42);
    r.stop();
    assert.deepEqual(r.take(), []);
});
