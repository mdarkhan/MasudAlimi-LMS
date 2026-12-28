import assert from 'node:assert/strict';
import { test } from 'node:test';
import { nextStep } from '../../resources/js/draw-steps.js';

test('a fast device draws more rows per step, but never jumps more than twofold or past 40', () => {
    assert.equal(nextStep(4, 1), 8);
    assert.equal(nextStep(30, 0), 40);
});

test('a slow device draws fewer rows per step, but always at least one', () => {
    assert.equal(nextStep(8, 48), 2);
    assert.equal(nextStep(1, 500), 1);
});

test('a reader waiting for a verse further down gets longer steps', () => {
    assert.equal(nextStep(10, 20, 40), 20);
});
