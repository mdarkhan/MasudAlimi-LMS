// The site's events → what each tool expects. Pure, tested by `npm test`. Names follow GA4's recommended events; Meta gets
// its standard event when there is one, otherwise a custom one in PascalCase.

const META = {
    sign_up: 'CompleteRegistration',
    search: 'Search',
    view_item: 'ViewContent',
    begin_checkout: 'InitiateCheckout',
    purchase: 'Purchase',
    join_group: 'Lead',
};
const ECOMMERCE = ['view_item', 'begin_checkout', 'purchase'];

const pascal = (name) => name.split('_').map((w) => w.charAt(0).toUpperCase() + w.slice(1)).join('');

/** → { method: 'track' | 'trackCustom', name, params } for fbq(). */
export function toMeta(name, params = {}) {
    let event = META[name];
    if (name === 'generate_lead') event = ['contact', 'ask_ustaz'].includes(params.lead_source) ? 'Contact' : 'SubmitApplication';
    const { items, search_term: term, transaction_id: _id, ...rest } = params;
    const out = { ...rest };
    if (term !== undefined) out.search_string = term;
    if (items?.length) {
        out.content_ids = items.map((i) => i.item_id);
        out.content_name = items[0].item_name;
        out.content_category = items[0].item_category;
        out.content_type = 'product';
    }
    return { method: event ? 'track' : 'trackCustom', name: event ?? pascal(name), params: out };
}

/** → the objects to push to GTM's dataLayer. Ecommerce ones go under `ecommerce`, cleared first so nothing carries over. */
export function toDataLayer(name, params = {}, id = undefined) {
    const extra = id ? { event_id: id } : {};
    return ECOMMERCE.includes(name)
        ? [{ ecommerce: null }, { event: name, ...extra, ecommerce: params }]
        : [{ event: name, ...extra, ...params }];
}

/** Send one event to every tool that is on. `win` is the window (or a stand-in in tests). */
export function dispatch(win, to, { name, params = {}, id }) {
    // With only gtag on the page its own call is enough; anything else may be reading the dataLayer.
    if (to.gtm || !to.ga4) {
        win.dataLayer = win.dataLayer || [];
        win.dataLayer.push(...toDataLayer(name, params, id));
    }
    if (to.ga4 && typeof win.gtag === 'function') win.gtag('event', name, params);
    if (to.meta && typeof win.fbq === 'function') {
        const m = toMeta(name, params);
        win.fbq(m.method, m.name, m.params, id ? { eventID: id } : undefined);
    }
}
