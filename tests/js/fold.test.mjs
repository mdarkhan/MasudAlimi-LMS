import test from 'node:test';
import assert from 'node:assert/strict';
import { restore } from '../../resources/js/fold.js';

test('a folder opens or closes only when this tab remembers it', () => {
    globalThis.location = { pathname: '/exams', search: '' };
    const el = (fold, open) => ({ dataset: { fold }, open });
    const list = [el('1', false), el('2', true), el('3', true)];
    const store = { getItem: (k) => ({ 'fold:/exams:1': '1', 'fold:/exams:2': '0' })[k] ?? null };
    restore({ querySelectorAll: () => list }, store);
    assert.deepEqual(list.map((e) => e.open), [true, false, true]);
});
