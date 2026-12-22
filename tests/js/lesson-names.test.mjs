import test from 'node:test';
import assert from 'node:assert/strict';
import { classTitle, parseName } from '../../resources/js/lesson-names.js';

const seerat = ['সীরাত', 'seerat'];
const cases = [
    ['26.mp3', 26, null, ''],
    ['সীরাত-২৬.mp3', 26, null, ''],
    ['Seerat 26.m4a', 26, null, ''],
    ['26_2026-12-20_হিজরতের ঘটনা.mp3', 26, '2026-12-20', 'হিজরতের ঘটনা'],
    ['২৬ - ২০-১২-২০২৬ - হিজরতের ঘটনা.mp3', 26, '2026-12-20', 'হিজরতের ঘটনা'],
    ['WhatsApp Audio 2026-12-20 at 10.30.15 AM.mp3', null, '2026-12-20', ''],
    ['AUD-20261220-WA0003.m4a', null, '2026-12-20', ''],
    ['Recording_20261220_103015.m4a', null, '2026-12-20', ''],
    ['Voice 003.m4a', null, null, ''],
    ['26 (1).mp3', 26, null, ''],
    ['সীরাত ক্লাস ২৬ | মাসউদ আলিমী', 26, null, ''],
    ['সীরাত পর্ব-২৬: বদরের ৩১৩ জন', 26, null, 'বদরের ৩১৩ জন'],
    ['হিজরতের ঘটনা.mp3', null, null, 'হিজরতের ঘটনা'],
    ['হিজরতের ঘটনা-26.mp3', 26, null, 'হিজরতের ঘটনা'],
    ['৩টি উপদেশ.mp3', null, null, '৩টি উপদেশ'],
    ['সীরাত-২৬, ২০ ডিসেম্বর ২০২৬', 26, '2026-12-20', ''],
    ['26_2026-13-45.mp3', 26, null, '2026-13-45'],
];
for (const [name, number, date, topic] of cases) {
    test(name, () => assert.deepEqual(parseName(name, seerat), { number, date, topic }));
}

test('titles', () => {
    assert.equal(classTitle('সীরাত', 6, ''), 'সীরাত-০৬');
    assert.equal(classTitle('সীরাত', 26, 'হিজরত'), 'সীরাত-২৬: হিজরত');
});
