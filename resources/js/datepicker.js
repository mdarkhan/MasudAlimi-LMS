// A Material-style date / date-time picker that replaces the browser's own one site-wide.
//
// Every <input type="date"> and <input type="datetime-local"> is enhanced: the input becomes
// hidden (it still carries the name and the ISO value the server expects — "Y-m-d" or
// "Y-m-d\TH:i"), and a button styled like the original field opens the dialog. Choosing a value
// writes it back and fires a real `change` event, so inline handlers such as
// onchange="this.form.submit()" keep working. min / max / required are honoured.
// Bengali UI → Bengali month names and digits (Intl 'bn-BD'); English UI → 'en-GB'.

const pad = (n) => String(n).padStart(2, '0');
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const parseDate = (s) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(s || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
};
const parseTime = (s) => {
    const m = /T(\d{2}):(\d{2})/.exec(s || '');
    return m ? { h: +m[1], m: +m[2] } : null;
};
const sameDay = (a, b) => a && b && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();

const isBn = () => (document.documentElement.lang || 'bn').startsWith('bn');
const loc = () => (isBn() ? 'bn-BD' : 'en-GB');
const num = (n, two = false) => {
    const s = two ? pad(n) : String(n);
    return isBn() ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s;
};
const fmt = (d, opts) => new Intl.DateTimeFormat(loc(), opts).format(d);
const t = (key) => ({
    bn: { cancel: 'বাতিল', ok: 'ঠিক আছে', clear: 'মুছুন', today: 'আজ', pick: 'তারিখ বাছুন', pickTime: 'তারিখ ও সময় বাছুন', am: 'AM', pm: 'PM', prev: 'আগের মাস', next: 'পরের মাস', year: 'বছর বাছুন' },
    en: { cancel: 'Cancel', ok: 'OK', clear: 'Clear', today: 'Today', pick: 'Pick a date', pickTime: 'Pick date & time', am: 'AM', pm: 'PM', prev: 'Previous month', next: 'Next month', year: 'Choose year' },
})[isBn() ? 'bn' : 'en'][key];

const ICON_CAL = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';
const ICON_CHEV = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';

/** The visible label of a value: "৭ ডিসেম্বর ২০২৬" / "৭ ডিসেম্বর ২০২৬ · ১০:৩০ অপরাহ্ণ". */
function label(value, withTime) {
    const d = parseDate(value);
    if (!d) return '';
    let s = fmt(d, { day: 'numeric', month: 'long', year: 'numeric' });
    const tm = withTime ? parseTime(value) : null;
    if (tm) s += ' · ' + timeLabel(tm.h, tm.m);
    return s;
}
function timeLabel(h, m) {
    const h12 = h % 12 === 0 ? 12 : h % 12;
    return `${num(h12)}:${num(m, true)} ${h < 12 ? t('am') : t('pm')}`;
}

/* ------------------------------------------------------------------ dialog */

let dlg = null;   // the one dialog element, built on first use
let st = null;    // the open picker's state

function build() {
    dlg = document.createElement('div');
    dlg.className = 'dp-backdrop';
    dlg.hidden = true;
    dlg.innerHTML = `
        <div class="dp" role="dialog" aria-modal="true">
            <header class="dp-head">
                <button type="button" class="dp-head-year" data-act="years"></button>
                <div class="dp-head-main">
                    <button type="button" class="dp-head-date" data-act="days"></button>
                    <button type="button" class="dp-head-time" data-act="hours"></button>
                </div>
            </header>
            <div class="dp-body"></div>
            <footer class="dp-foot">
                <button type="button" class="dp-btn dp-clear" data-act="clear"></button>
                <span class="dp-spacer"></span>
                <button type="button" class="dp-btn" data-act="cancel"></button>
                <button type="button" class="dp-btn dp-ok" data-act="ok"></button>
            </footer>
        </div>`;
    document.body.appendChild(dlg);

    dlg.addEventListener('click', (e) => {
        if (e.target === dlg) return close();
        const b = e.target.closest('[data-act]');
        if (!b || b.disabled) return;
        const act = b.dataset.act;
        if (act === 'cancel') return close();
        if (act === 'ok') return commit();
        if (act === 'clear') { st.input.value = ''; fire(st); return close(); }
        if (act === 'years' || act === 'days' || act === 'hours' || act === 'minutes') { st.view = act; return render(); }
        if (act === 'prev' || act === 'next') { st.month = new Date(st.month.getFullYear(), st.month.getMonth() + (act === 'prev' ? -1 : 1), 1); return render('slide-' + act); }
        if (act === 'day') {
            st.sel = parseDate(b.dataset.v);
            if (st.withTime) { st.view = 'hours'; }
            return render();
        }
        if (act === 'year') {
            const y = +b.dataset.v;
            st.sel = clamp(new Date(y, st.sel.getMonth(), Math.min(st.sel.getDate(), new Date(y, st.sel.getMonth() + 1, 0).getDate())));
            st.month = new Date(st.sel.getFullYear(), st.sel.getMonth(), 1);
            st.view = 'days';
            return render();
        }
        if (act === 'ampm') { const pm = b.dataset.v === 'pm'; st.h = (st.h % 12) + (pm ? 12 : 0); return render(); }
    });
    dlg.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        if (e.key === 'Tab') trapFocus(e);
    });
}

function clamp(d) {
    if (st.min && d < st.min) return new Date(st.min);
    if (st.max && d > st.max) return new Date(st.max);
    return d;
}

function open(input, trigger) {
    if (!dlg) build();
    const withTime = input.dataset.dpType === 'datetime-local';
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const min = parseDate(input.min), max = parseDate(input.max);
    st = { input, withTime, today, min, max, view: 'days', trigger, opener: trigger };
    st.sel = parseDate(input.value) || clamp(new Date(today));
    const tm = parseTime(input.value);
    st.h = tm ? tm.h : 10;
    st.m = tm ? tm.m : 0;
    st.month = new Date(st.sel.getFullYear(), st.sel.getMonth(), 1);

    dlg.querySelector('.dp').setAttribute('aria-label', withTime ? t('pickTime') : t('pick'));
    dlg.querySelector('[data-act=cancel]').textContent = t('cancel');
    dlg.querySelector('[data-act=ok]').textContent = t('ok');
    const clr = dlg.querySelector('[data-act=clear]');
    clr.textContent = t('clear');
    clr.hidden = input.required || !input.value;
    dlg.querySelector('.dp').classList.toggle('dp-has-time', withTime);

    render();
    dlg.hidden = false;
    document.documentElement.classList.add('dp-open');
    requestAnimationFrame(() => {
        dlg.classList.add('dp-in');
        (dlg.querySelector('.dp-day.is-sel') || dlg.querySelector('[data-act=ok]')).focus({ preventScroll: true });
    });
}

function close() {
    if (!dlg || dlg.hidden) return;
    dlg.classList.remove('dp-in');
    document.documentElement.classList.remove('dp-open');
    const opener = st?.opener;
    setTimeout(() => { dlg.hidden = true; }, 160);
    opener?.focus?.({ preventScroll: true });
}

function commit() {
    let v = iso(st.sel);
    if (st.withTime) v += `T${pad(st.h)}:${pad(st.m)}`;
    st.input.value = v;
    fire(st);
    close();
}

function fire(s) {
    s.trigger.querySelector('.dp-trigger-text').textContent = label(s.input.value, s.withTime) || s.input.dataset.dpPlaceholder;
    s.trigger.classList.toggle('dp-empty', !s.input.value);
    s.input.dispatchEvent(new Event('input', { bubbles: true }));
    s.input.dispatchEvent(new Event('change', { bubbles: true }));
}

function trapFocus(e) {
    const items = [...dlg.querySelectorAll('button:not([disabled]):not([hidden])')].filter((b) => b.offsetParent !== null);
    if (!items.length) return;
    const first = items[0], last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
}

/* ------------------------------------------------------------------ render */

function render(anim = '') {
    const head = dlg.querySelector('.dp-head');
    head.querySelector('.dp-head-year').textContent = num(st.sel.getFullYear());
    head.querySelector('.dp-head-year').classList.toggle('is-on', st.view === 'years');
    head.querySelector('.dp-head-year').setAttribute('aria-label', t('year'));
    const dateBtn = head.querySelector('.dp-head-date');
    dateBtn.textContent = fmt(st.sel, { weekday: 'short', day: 'numeric', month: 'long' });
    dateBtn.classList.toggle('is-on', st.view === 'days');
    const timeBtn = head.querySelector('.dp-head-time');
    timeBtn.hidden = !st.withTime;
    if (st.withTime) {
        const h12 = st.h % 12 === 0 ? 12 : st.h % 12;
        timeBtn.innerHTML = `<span data-act="hours" class="${st.view === 'hours' ? 'is-on' : ''}">${num(h12)}</span>:<span data-act="minutes" class="${st.view === 'minutes' ? 'is-on' : ''}">${num(st.m, true)}</span> <small>${st.h < 12 ? t('am') : t('pm')}</small>`;
        timeBtn.classList.toggle('is-on', st.view === 'hours' || st.view === 'minutes');
    }

    const body = dlg.querySelector('.dp-body');
    body.innerHTML = st.view === 'years' ? years() : (st.view === 'hours' || st.view === 'minutes') ? clock() : days();
    if (anim) { body.firstElementChild?.classList.add(anim); }
    if (st.view === 'years') body.querySelector('.is-sel')?.scrollIntoView({ block: 'center' });
    if (st.view === 'hours' || st.view === 'minutes') bindClock(body.querySelector('.dp-clock'));
}

function days() {
    const y = st.month.getFullYear(), mo = st.month.getMonth();
    const first = new Date(y, mo, 1);
    const count = new Date(y, mo + 1, 0).getDate();
    const prevOk = !st.min || new Date(y, mo, 0) >= st.min;
    const nextOk = !st.max || new Date(y, mo + 1, 1) <= st.max;

    // Weekday letters, Sunday first.
    const wk = Array.from({ length: 7 }, (_, i) => fmt(new Date(2023, 0, 1 + i), { weekday: 'narrow' }));
    let cells = '';
    for (let i = 0; i < first.getDay(); i++) cells += '<span></span>';
    for (let d = 1; d <= count; d++) {
        const date = new Date(y, mo, d);
        const off = (st.min && date < st.min) || (st.max && date > st.max);
        const cls = ['dp-day', sameDay(date, st.sel) && 'is-sel', sameDay(date, st.today) && 'is-today'].filter(Boolean).join(' ');
        cells += `<button type="button" class="${cls}" data-act="day" data-v="${iso(date)}" ${off ? 'disabled' : ''} aria-label="${fmt(date, { dateStyle: 'full' })}" ${sameDay(date, st.sel) ? 'aria-pressed="true"' : ''}>${num(d)}</button>`;
    }
    return `<div class="dp-days">
        <div class="dp-month">
            <button type="button" class="dp-nav dp-nav-prev" data-act="prev" aria-label="${t('prev')}" ${prevOk ? '' : 'disabled'}>${ICON_CHEV}</button>
            <button type="button" class="dp-month-title" data-act="years">${fmt(first, { month: 'long', year: 'numeric' })}</button>
            <button type="button" class="dp-nav" data-act="next" aria-label="${t('next')}" ${nextOk ? '' : 'disabled'}>${ICON_CHEV}</button>
        </div>
        <div class="dp-week">${wk.map((w) => `<span>${w}</span>`).join('')}</div>
        <div class="dp-grid">${cells}</div>
    </div>`;
}

function years() {
    const now = st.today.getFullYear();
    const from = st.min ? st.min.getFullYear() : now - 60;
    const to = st.max ? st.max.getFullYear() : now + 10;
    let out = '';
    for (let y = to; y >= from; y--) {
        out += `<button type="button" class="dp-year ${y === st.sel.getFullYear() ? 'is-sel' : ''}" data-act="year" data-v="${y}">${num(y)}</button>`;
    }
    return `<div class="dp-years">${out}</div>`;
}

function clock() {
    const hours = st.view === 'hours';
    const size = 232, c = size / 2, r = 92;
    const value = hours ? (st.h % 12 === 0 ? 12 : st.h % 12) : st.m;
    const angle = hours ? (value % 12) * 30 : value * 6;
    const rad = (a) => ((a - 90) * Math.PI) / 180;
    let nums = '';
    for (let i = 0; i < 12; i++) {
        const v = hours ? (i === 0 ? 12 : i) : i * 5;
        const x = c + r * Math.cos(rad(i * 30)), y = c + r * Math.sin(rad(i * 30));
        const on = hours ? v === value : v === value;
        nums += `<span class="dp-num ${on ? 'is-sel' : ''}" style="left:${x}px;top:${y}px">${num(v, !hours)}</span>`;
    }
    const hx = c + r * Math.cos(rad(angle)), hy = c + r * Math.sin(rad(angle));
    const pm = st.h >= 12;
    return `<div class="dp-time">
        <div class="dp-clock" style="width:${size}px;height:${size}px" role="slider" tabindex="0"
             aria-label="${hours ? 'hour' : 'minute'}" aria-valuenow="${value}" aria-valuemin="${hours ? 1 : 0}" aria-valuemax="${hours ? 12 : 59}">
            <svg width="${size}" height="${size}" aria-hidden="true">
                <line x1="${c}" y1="${c}" x2="${hx}" y2="${hy}" class="dp-hand"/>
                <circle cx="${c}" cy="${c}" r="4" class="dp-hub"/>
                <circle cx="${hx}" cy="${hy}" r="18" class="dp-knob"/>
                ${!hours && value % 5 ? `<circle cx="${hx}" cy="${hy}" r="3" class="dp-knob-dot"/>` : ''}
            </svg>
            ${nums}
        </div>
        <div class="dp-ampm">
            <button type="button" data-act="ampm" data-v="am" class="${pm ? '' : 'is-sel'}">${t('am')}</button>
            <button type="button" data-act="ampm" data-v="pm" class="${pm ? 'is-sel' : ''}">${t('pm')}</button>
        </div>
    </div>`;
}

function bindClock(el) {
    const hours = st.view === 'hours';
    // render() replaces the clock on every move, so a drag is followed on the window.
    const at = (e) => {
        const c = dlg.querySelector('.dp-clock');
        const b = c.getBoundingClientRect();
        let a = (Math.atan2(e.clientY - b.top - b.height / 2, e.clientX - b.left - b.width / 2) * 180) / Math.PI + 90;
        if (a < 0) a += 360;
        if (hours) st.h = (Math.round(a / 30) % 12) + (st.h >= 12 ? 12 : 0);
        else st.m = Math.round(a / 6) % 60;
        render();
    };
    el.addEventListener('pointerdown', (e) => {
        e.preventDefault();
        at(e);
        const move = (ev) => at(ev);
        const up = () => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', up);
            if (hours) { st.view = 'minutes'; render(); }
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
    });
    el.addEventListener('keydown', (e) => {
        const step = { ArrowUp: 1, ArrowRight: 1, ArrowDown: -1, ArrowLeft: -1 }[e.key];
        if (!step) { if (e.key === 'Enter' && hours) { st.view = 'minutes'; render(); } return; }
        e.preventDefault();
        if (hours) st.h = (st.h + step + 24) % 24; else st.m = (st.m + step + 60) % 60;
        render();
        dlg.querySelector('.dp-clock')?.focus();
    });
}

/* ------------------------------------------------------------------ enhance */

function enhance(input) {
    if (input.dataset.dp) return;
    const type = input.type;
    input.dataset.dp = '1';
    input.dataset.dpType = type;
    input.dataset.dpPlaceholder = input.placeholder || (type === 'datetime-local' ? t('pickTime') : t('pick'));

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = (input.className ? input.className + ' ' : '') + 'dp-trigger';
    if (!input.value) trigger.classList.add('dp-empty');
    trigger.innerHTML = `${ICON_CAL}<span class="dp-trigger-text"></span>`;
    trigger.querySelector('.dp-trigger-text').textContent = label(input.value, type === 'datetime-local') || input.dataset.dpPlaceholder;
    const aria = input.getAttribute('aria-label');
    if (aria) trigger.setAttribute('aria-label', aria);
    if (input.disabled) trigger.disabled = true;
    if (input.getAttribute('aria-invalid')) trigger.setAttribute('aria-invalid', 'true');
    if (input.id) {
        trigger.id = input.id + '__picker';
        document.querySelectorAll(`label[for="${CSS.escape(input.id)}"]`).forEach((l) => l.setAttribute('for', trigger.id));
    }

    input.type = 'hidden';
    input.after(trigger);
    trigger.addEventListener('click', () => open(input, trigger));
    // Keep the label in sync if something else sets the value (a form reset, or a script that sets
    // input.value and then dispatches 'dp:sync' on the input — e.g. the Zakat day card restoring a date).
    const sync = () => { trigger.querySelector('.dp-trigger-text').textContent = label(input.value, type === 'datetime-local') || input.dataset.dpPlaceholder; };
    input.closest('form')?.addEventListener('reset', () => setTimeout(sync));
    input.addEventListener('dp:sync', sync);
}

function scan(root = document) {
    root.querySelectorAll?.('input[type="date"], input[type="datetime-local"]').forEach(enhance);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => scan());
else scan();
new MutationObserver((list) => {
    for (const m of list) for (const n of m.addedNodes) if (n.nodeType === 1) {
        if (n.matches?.('input[type="date"], input[type="datetime-local"]')) enhance(n);
        else scan(n);
    }
}).observe(document.documentElement, { childList: true, subtree: true });
