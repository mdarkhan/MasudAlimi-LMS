import test from 'node:test';
import assert from 'node:assert/strict';
import { isDue, pause, plan } from '../../resources/js/on-time.js';

test('a part is due when its time has come, also in a hidden tab', () => {
    const p = plan({ in: '5000' }, 1000, 200);
    assert.equal(isDue(p, 6199, false), false);
    assert.equal(isDue(p, 6200, false), true);
    assert.equal(isDue(p, 6200, true), true);
});

test('looking now and then waits until the page is seen', () => {
    const p = plan({ every: '30' }, 0);
    assert.equal(isDue(p, 29999, false), false);
    assert.equal(isDue(p, 30000, true), false);
    assert.equal(isDue(p, 30000, false), true);
});

test('a part without a time is never due', () => {
    assert.equal(isDue(plan({}, 0), Number.MAX_SAFE_INTEGER, false), false);
    assert.equal(isDue(plan({ in: '0' }, 0), 0, false), true);
});

test('after failures it tries again, ever more slowly, at most a minute apart', () => {
    assert.deepEqual([1, 2, 3, 9].map(pause), [3, 6, 12, 60]);
});
