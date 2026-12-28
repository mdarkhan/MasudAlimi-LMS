import test from 'node:test';
import assert from 'node:assert/strict';
import { branches, merge, threads } from '../../resources/js/live-comments.js';

const c = (id, more = {}) => ({ id, parent: null, likes: 0, answered: false, staff: false, ...more });

test('new comments join in order and a changed one replaces its old self', () => {
    const list = merge([c(1), c(3)], [c(2), c(3, { likes: 4 })]);
    assert.deepEqual(list.map((x) => x.id), [1, 2, 3]);
    assert.equal(list[2].likes, 4);
});

test('a removed comment goes, with its replies; a removal of something never seen does nothing', () => {
    const list = merge([c(1), c(2, { parent: 1 }), c(3)], [{ id: 1, parent: null, removed: true }, { id: 9, parent: null, removed: true }]);
    assert.deepEqual(list.map((x) => x.id), [3]);
});

test('a reply whose comment is not on the page is left out', () => {
    assert.deepEqual(merge([c(5)], [c(6, { parent: 2 })]).map((x) => x.id), [5]);
});

test('views: most liked first, and the ones still waiting for the ustaz', () => {
    const list = [c(1, { likes: 1 }), c(2, { likes: 5, answered: true }), c(3), c(4, { staff: true }), c(5, { parent: 1, likes: 9 })];
    assert.deepEqual(threads(list, 'all').map((x) => x.id), [1, 2, 3, 4]);
    assert.deepEqual(threads(list, 'top').map((x) => x.id), [2, 1]);
    assert.deepEqual(threads(list, 'open').map((x) => x.id), [1, 3]);
});

test('branches: two steps in at most, deeper answers join with a name, and orphans move up', () => {
    const r = (id, to = null) => c(id, { parent: 1, to, name: `n${id}` });
    const list = [c(1), r(2), r(3, 2), r(4, 3), r(5), c(6), r(7, 6)];
    const { kids, at, total } = branches(list);
    assert.deepEqual(kids[1].map((x) => x.id), [2, 5, 7]);   // 7 names a comment of another thread: ignored
    assert.deepEqual(kids[2].map((x) => x.id), [3, 4]);
    assert.deepEqual([at[3], at[4], at[2], at[7]], ['n2', 'n3', undefined, undefined]);
    assert.equal(total[1], 5);
    const without = branches(merge(list, [{ id: 2, removed: true }]));
    assert.deepEqual(without.kids[1].map((x) => x.id), [3, 5, 7]);
    assert.deepEqual(without.kids[3].map((x) => x.id), [4]);
});
