import test from 'node:test';
import assert from 'node:assert/strict';
import { follow, loudness, wave } from '../../resources/js/live-level.js';

const at = (db) => loudness(10 ** (db / 20));

test('quiet stays low, speech moves in the middle, only very loud fills the meter', () => {
    assert.equal(loudness(0), 0);
    assert.equal(at(-60), 0);
    assert.ok(at(-40) < 0.2);
    assert.ok(at(-25) > 0.3 && at(-25) < 0.6);
    assert.ok(at(-12) < 0.9);
    assert.equal(loudness(1), 1);
});

test('it rises faster than it falls, and the newest sound is on the right', () => {
    assert.ok(follow(0, 1) > 1 - follow(1, 0));
    const el = { children: [0, 1, 2].map(() => ({ style: {} })) };
    wave(el)(1);
    assert.deepEqual(el.children.map((b) => b.style.transform), ['scaleY(0.080)', 'scaleY(0.080)', 'scaleY(0.700)']);
});
