import test from 'node:test';
import assert from 'node:assert/strict';
import { dispatch, toDataLayer, toMeta } from '../../resources/js/track-map.js';

const course = { currency: 'BDT', value: 500, transaction_id: 'REG-1', items: [{ item_id: 'seerat', item_name: 'সীরাত', item_category: 'course', price: 500, quantity: 1 }] };
const fakeWindow = () => {
    const calls = { gtag: [], fbq: [] };
    return { calls, gtag: (...a) => calls.gtag.push(a), fbq: (...a) => calls.fbq.push(a) };
};

test('Meta gets its standard events, custom ones otherwise', () => {
    assert.equal(toMeta('sign_up', { method: 'email' }).name, 'CompleteRegistration');
    assert.equal(toMeta('generate_lead', { lead_source: 'contact' }).name, 'Contact');
    assert.equal(toMeta('generate_lead', { lead_source: 'scholarship' }).name, 'SubmitApplication');
    assert.deepEqual(toMeta('search', { search_term: 'সীরাত' }).params, { search_string: 'সীরাত' });
    assert.deepEqual([toMeta('exam_start').method, toMeta('exam_start').name], ['trackCustom', 'ExamStart']);
    const p = toMeta('purchase', course);
    assert.equal(p.name, 'Purchase');
    assert.deepEqual(p.params, { currency: 'BDT', value: 500, content_ids: ['seerat'], content_name: 'সীরাত', content_category: 'course', content_type: 'product' });
});

test('GTM: ecommerce events are nested and cleared first, others are flat', () => {
    assert.deepEqual(toDataLayer('purchase', course, 'x'), [{ ecommerce: null }, { event: 'purchase', event_id: 'x', ecommerce: course }]);
    assert.deepEqual(toDataLayer('login', { method: 'google' }), [{ event: 'login', method: 'google' }]);
});

test('each tool is called once, and only when its own code is on the page', () => {
    const gtm = fakeWindow();   // GTM may have loaded gtag and fbq itself: its tags send those, not we
    dispatch(gtm, { gtm: true, ga4: false, meta: false }, { name: 'login' });
    assert.equal(gtm.dataLayer.length, 1);
    assert.deepEqual(gtm.calls, { gtag: [], fbq: [] });

    const direct = fakeWindow();
    dispatch(direct, { gtm: false, ga4: true, meta: true }, { name: 'purchase', params: course, id: 'e1' });
    assert.equal(direct.dataLayer, undefined);
    assert.deepEqual(direct.calls.gtag, [['event', 'purchase', course]]);
    assert.deepEqual(direct.calls.fbq[0].slice(0, 2), ['track', 'Purchase']);
    assert.deepEqual(direct.calls.fbq[0][3], { eventID: 'e1' });
});
