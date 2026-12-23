import test from 'node:test';
import assert from 'node:assert/strict';
import { isAnimated, renamed, targetSize } from '../../resources/js/image-shrink.js';

const bytes = (text) => Uint8Array.from(text, (c) => c.charCodeAt(0));

test('a wide picture is scaled to the limit, a small one is never enlarged', () => {
    assert.deepEqual(targetSize(3200, 1800), { width: 1600, height: 900 });
    assert.deepEqual(targetSize(800, 600), { width: 800, height: 600 });
    assert.deepEqual(targetSize(5000, 1), { width: 1600, height: 1 });
});

test('moving pictures are recognised', () => {
    assert.equal(isAnimated(bytes('RIFF1234WEBPVP8X....ANIM')), true);
    assert.equal(isAnimated(bytes('\x89PNG....IHDR....acTL')), true);
    assert.equal(isAnimated(bytes('RIFF1234WEBPVP8 ')), false);
    assert.equal(isAnimated(bytes('\x89PNG....IHDR....IDAT')), false);
});

test('the name follows the new type', () => {
    assert.equal(renamed('কভার.ছবি.png', 'image/webp'), 'কভার.ছবি.webp');
    assert.equal(renamed('photo', 'image/jpeg'), 'photo.jpg');
});
