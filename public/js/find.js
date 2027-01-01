/**
 * Find Jobs.
 *
 *   1. The search: Where, When and Pay open floating panels that fill in the form's plain boxes.
 *   2. The results: filters, sorting and pages update in place.
 *   4. Sort: a row of four on computers and tablets, a small ticket with a list on phones.
 *   3. The ripping stub: click a job and its stub tears off and opens into the details.
 *
 * Without this file the plain boxes and pages still work, but a job cannot be opened. Uses the helpers app.js shares as window.GigApp.
 */
(() => {
    'use strict';

    const app = window.GigApp;
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    const narrow = window.matchMedia('(max-width: 1000px)');
    const make = (tag, className, text) => {
        const el = document.createElement(tag);
        if (className) { el.className = className; }
        if (text !== undefined) { el.textContent = text; }
        return el;
    };
    const gigs = (count) => `${count} ${count === 1 ? 'job' : 'jobs'}`;

    if (!app || !$('[data-job-search]')) {
        return;
    }

    /* ----------------------------------------------------------------------
       1. The search
       ---------------------------------------------------------------------- */

    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const iso = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
    const day = (text) => { const [y, m, d] = text.split('-').map(Number); return new Date(y, m - 1, d); };
    const plus = (text, days) => { const date = day(text); date.setDate(date.getDate() + days); return iso(date); };
    const short = (text) => `${day(text).getDate()} ${MONTHS[day(text).getMonth()].slice(0, 3)}`;

    function searchUrl(form, extra) {
        const params = new URLSearchParams();
        new FormData(form).forEach((value, key) => {
            if (typeof value === 'string' && value !== '') { params.append(key, value); }
        });
        Object.entries(extra || {}).forEach(([key, value]) => params.set(key, value));
        const query = params.toString();
        return form.action + (query ? `?${query}` : '');
    }

    let closePanels = () => {};

    function initSearch(form) {
        const holder = $('[data-find-panels]', form);
        const plain = $('[data-find-plain]', form);
        const template = document.getElementById('find-panels');
        if (!holder || !plain || !template) {
            return;
        }
        holder.replaceChildren(template.content.cloneNode(true));
        form.classList.add('is-live');
        plain.hidden = true;

        const today = form.dataset.today;
        const field = (name) => plain.querySelector(`[name="${name}"]:not([type="radio"])`);
        const state = field('state');
        const district = field('location_id');
        const from = field('date_from');
        const to = field('date_to');
        const min = field('pay_min');
        const max = field('pay_max');
        const kinds = $$('[name="pay_type"]', plain);
        const kind = () => (kinds.find((radio) => radio.checked) || { value: '' }).value;
        const panel = (name) => $(`[data-panel="${name}"]`, holder);
        const opener = (name) => $(`[data-find-open="${name}"]`, form);
        const back = $('[data-find-back]', form);
        const places = new Map($$('optgroup', district).map((group) => [group.dataset.state, $$('option', group).map((option) => ({ id: option.value, name: option.textContent.trim() }))]));
        const box = plain.querySelector('[data-pay-filter]');
        let range = box.dataset.floor ? { floor: Number(box.dataset.floor), ceil: Number(box.dataset.ceil), step: Number(box.dataset.step) || 1, amounts: JSON.parse(box.dataset.amounts || '[]') } : null;
        let month = (from.value && from.value > today ? from.value : today).slice(0, 7);
        let open = null;
        let before = '';
        let timer = null;
        let request = null;

        // ---- words on the bar
        const money = (n) => (Number.isInteger(n) ? String(n) : n.toFixed(2));
        const words = {
            where: () => {
                if (district.value) { return district.selectedOptions[0].textContent.trim(); }
                return state.value;
            },
            when: () => {
                const a = from.value;
                const b = to.value;
                if (a && b) { return a === b ? short(a) : `${short(a)} to ${short(b)}`; }
                if (a) { return `From ${short(a)}`; }
                return b ? `Until ${short(b)}` : '';
            },
            pay: () => {
                const chosen = kinds.find((radio) => radio.checked && radio.value);
                if (!chosen) { return ''; }
                const label = chosen.nextElementSibling.textContent.trim();
                const unit = label.toLowerCase();
                if (min.value && max.value) { return `RM ${money(Number(min.value))} to ${money(Number(max.value))} ${unit}`; }
                if (min.value) { return `RM ${money(Number(min.value))}+ ${unit}`; }
                return max.value ? `Up to RM ${money(Number(max.value))} ${unit}` : label;
            },
        };

        // ---- how many gigs these choices would give: asked from the server, a moment after the last change
        const ask = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(async () => {
                if (request) { request.abort(); }
                request = new AbortController();
                try {
                    const response = await fetch(searchUrl(form, { peek: '1' }), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: request.signal });
                    if (!response.ok || !(response.headers.get('Content-Type') || '').includes('json')) { throw new Error('no count'); }
                    const answer = await response.json();
                    $$('[data-find-show]', holder).forEach((button) => { button.textContent = answer.total ? `Show ${gigs(answer.total)}` : 'No jobs match'; });
                    if (answer.pay && kind()) { range = answer.pay; payPanel(); }
                } catch (error) {
                    if (error.name !== 'AbortError') { $$('[data-find-show]', holder).forEach((button) => { button.textContent = 'Show jobs'; }); }
                }
            }, 160);
        };
        const paint = () => {
            Object.entries(words).forEach(([name, text]) => {
                const button = opener(name);
                const now = text();
                $('b', button).textContent = now || button.dataset.none;
                button.classList.toggle('is-set', now !== '');
            });
            where();
            when();
            payPanel();
        };
        const changed = () => { paint(); ask(); };

        // ---- where
        const row = (text, on, pick) => {
            const button = make('button', '', text);
            button.type = 'button';
            button.setAttribute('aria-pressed', String(on));
            button.addEventListener('click', pick);
            return button;
        };
        const stateList = $('[data-wh-state]', holder);
        const districtList = $('[data-wh-district]', holder);
        function where() {
            const keep = [stateList.scrollTop, districtList.scrollTop];
            const list = [stateList, districtList].find((column) => column.contains(document.activeElement));
            const text = list ? document.activeElement.textContent : '';
            stateList.replaceChildren(
                row('Anywhere', !state.value, () => { state.value = ''; district.value = ''; changed(); }),
                ...[...places.keys()].map((name) => row(name, state.value === name, () => {
                    if (state.value !== name) { district.value = ''; districtList.scrollTop = 0; }
                    state.value = name;
                    changed();
                }))
            );
            if (state.value) {
                districtList.replaceChildren(
                    row(`All of ${state.value}`, !district.value, () => { district.value = ''; changed(); }),
                    ...places.get(state.value).map((place) => row(place.name, district.value === place.id, () => { district.value = place.id; changed(); }))
                );
            } else {
                districtList.replaceChildren(make('p', 'wh-tip', 'Choose a state to see its districts.'));
            }
            [stateList.scrollTop, districtList.scrollTop] = keep;
            // The buttons are new, so the keyboard goes back to the one that was chosen.
            const again = list && $$('button', list).find((button) => button.textContent === text);
            if (again) { again.focus({ preventScroll: true }); }
        }
        if (district.value && !state.value) { state.value = district.selectedOptions[0].parentElement.dataset.state; }

        // ---- when: always six weeks, so the panel never changes height
        const days = $('[data-days]', holder);
        const weekday = day(today).getDay();
        const saturday = plus(today, weekday === 0 ? -1 : 6 - weekday);
        const quicks = { today: [today, today], weekend: [saturday < today ? today : saturday, plus(saturday, 1)], week: [today, plus(today, 6)] };
        const pickDay = (text) => {
            if (!from.value || to.value || text < from.value) { from.value = text; to.value = ''; } else { to.value = text; }
            changed();
        };
        function when() {
            const [y, m] = month.split('-').map(Number);
            const lead = (new Date(y, m - 1, 1).getDay() + 6) % 7;
            const size = new Date(y, m, 0).getDate();
            $('[data-month-name]', holder).textContent = `${MONTHS[m - 1]} ${y}`;
            $('[data-month="-1"]', holder).disabled = month <= today.slice(0, 7);
            const focused = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.day : null;
            const cells = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((name) => make('span', '', name));
            for (let i = 0; i < 42; i++) {
                const n = i - lead + 1;
                const button = make('button');
                button.type = 'button';
                if (n < 1 || n > size) {
                    button.className = 'is-none';
                    button.disabled = true;
                } else {
                    const text = `${month}-${String(n).padStart(2, '0')}`;
                    const a = from.value;
                    const b = to.value;
                    button.textContent = n;
                    button.dataset.day = text;
                    button.disabled = text < today;
                    button.setAttribute('aria-label', `${n} ${MONTHS[m - 1]} ${y}`);
                    button.classList.toggle('is-from', a !== '' && text === a);
                    button.classList.toggle('is-to', (b !== '' && text === b) || (a !== '' && b === '' && text === a));
                    button.classList.toggle('is-in', a !== '' && b !== '' && text >= a && text <= b);
                    button.addEventListener('click', () => pickDay(text));
                }
                cells.push(button);
            }
            days.replaceChildren(...cells);
            if (focused) {
                const again = $(`[data-day="${focused}"]`, days);
                if (again) { again.focus({ preventScroll: true }); }
            }
            $$('[data-quick]', holder).forEach((button) => {
                const [a, b] = quicks[button.dataset.quick];
                button.setAttribute('aria-pressed', String(from.value === a && to.value === b));
            });
            const now = words.when();
            $('[data-when-say]', holder).textContent = from.value && !to.value
                ? `From ${short(from.value)}. Select another day to set an end date.`
                : (now ? `Jobs on any of these days: ${now}` : 'Select the first and last day you are available.');
        }
        $$('[data-month]', holder).forEach((button) => button.addEventListener('click', () => {
            const [y, m] = month.split('-').map(Number);
            month = iso(new Date(y, m - 1 + Number(button.dataset.month), 1)).slice(0, 7);
            paint();
        }));
        $$('[data-quick]', holder).forEach((button) => button.addEventListener('click', () => {
            const [a, b] = quicks[button.dataset.quick];
            const same = from.value === a && to.value === b;
            from.value = same ? '' : a;
            to.value = same ? '' : b;
            month = (same ? today : a).slice(0, 7);
            changed();
        }));

        // ---- pay: the type, two handles, and one dot for every gig
        const lo = $('[data-lo]', holder);
        const hi = $('[data-hi]', holder);
        const boxes = { min: $('[data-box="min"]', holder), max: $('[data-box="max"]', holder) };
        function payPanel() {
            $$('[data-pay-kind]', holder).forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.payKind === kind())));
            const ready = kind() !== '' && range !== null;
            $('[data-pay-range]', holder).hidden = !ready;
            $('[data-pay-tip]', holder).hidden = ready;
            if (!ready) {
                $('[data-pay-say]', holder).textContent = '';
                return;
            }
            const a = min.value === '' ? range.floor : Number(min.value);
            const b = max.value === '' ? range.ceil : Number(max.value);
            const at = (n) => Math.min(100, Math.max(0, ((n - range.floor) / (range.ceil - range.floor)) * 100));
            [lo, hi].forEach((input) => { input.min = range.floor; input.max = range.ceil; input.step = range.step; });
            lo.value = a;
            hi.value = b;
            lo.style.zIndex = a >= range.ceil - range.step ? '3' : '1';
            hi.style.zIndex = '2';
            const fill = $('[data-fill]', holder);
            fill.style.left = `${at(a)}%`;
            fill.style.right = `${100 - at(b)}%`;
            $('[data-dots]', holder).replaceChildren(...range.amounts.map((amount) => {
                const dot = make('span', `pay-dot${amount < a || amount > b ? ' is-out' : ''}`);
                dot.style.left = `${at(amount)}%`;
                return dot;
            }));
            [[boxes.min, min.value, range.floor], [boxes.max, max.value, range.ceil]].forEach(([input, value, end]) => {
                if (document.activeElement !== input) { input.value = value; }
                input.placeholder = end;
            });
            const inside = range.amounts.filter((amount) => amount >= a && amount <= b).length;
            $('[data-pay-say]', holder).textContent = `${gigs(inside)} in this range. Each dot represents one job.`;
        }
        // The ends of the slider mean "no limit", so the boxes stay empty there.
        const slide = (which, value) => {
            if (which === 'lo') {
                const n = Math.min(value, max.value === '' ? range.ceil : Number(max.value));
                min.value = n <= range.floor ? '' : n;
            } else {
                const n = Math.max(value, min.value === '' ? range.floor : Number(min.value));
                max.value = n >= range.ceil ? '' : n;
            }
            changed();
        };
        lo.addEventListener('input', () => slide('lo', Number(lo.value)));
        hi.addEventListener('input', () => slide('hi', Number(hi.value)));
        [[boxes.min, min], [boxes.max, max]].forEach(([input, target]) => {
            input.addEventListener('input', () => { target.value = input.value === '' || Number(input.value) < 0 ? '' : input.value; changed(); });
            input.addEventListener('change', () => { // typed the wrong way round: swap them
                if (min.value !== '' && max.value !== '' && Number(min.value) > Number(max.value)) { [min.value, max.value] = [max.value, min.value]; changed(); }
            });
            input.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); input.blur(); apply(); } });
        });
        $$('[data-pay-kind]', holder).forEach((button) => button.addEventListener('click', () => {
            if (kind() === button.dataset.payKind) { return; }
            kinds.forEach((radio) => { radio.checked = radio.value === button.dataset.payKind; });
            min.value = '';
            max.value = '';
            range = null;
            changed();
        }));

        // ---- opening and closing
        const close = (focus) => {
            if (!open) { return; }
            const name = open;
            open = null;
            panel(name).hidden = true;
            panel(name).classList.remove('is-open');
            opener(name).setAttribute('aria-expanded', 'false');
            back.hidden = true;
            if (focus) { opener(name).focus({ preventScroll: true }); }
        };
        const apply = () => {
            close(false);
            if (searchUrl(form) !== before) { form.requestSubmit(); }
        };
        const show = (name) => {
            if (open === name) { apply(); return; }
            closeSort(false);
            if (!open) { before = searchUrl(form); }
            close(false);
            open = name;
            const p = panel(name);
            const button = opener(name);
            p.hidden = false;
            back.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            // Under its own button, and never past the edge of the page.
            const o = form.getBoundingClientRect();
            const r = button.getBoundingClientRect();
            p.style.setProperty('--top', `${r.bottom - o.top + 10}px`);
            p.style.setProperty('--left', `${Math.max(0, Math.min(r.left - o.left, o.width - p.offsetWidth))}px`);
            p.classList.add('is-open');
            changed();
            // The keyboard goes into the panel: to the current choice, or the first one.
            const first = $('[aria-pressed="true"]', p) || $('button[aria-pressed], .is-from', p);
            if (first) { first.focus({ preventScroll: true }); }
        };
        ['where', 'when', 'pay'].forEach((name) => opener(name).addEventListener('click', () => show(name)));
        back.addEventListener('click', apply);
        form.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && open) {
                event.preventDefault();
                const name = open;
                apply();
                opener(name).focus({ preventScroll: true });
            }
        });
        $$('[data-find-show]', holder).forEach((button) => button.addEventListener('click', apply));
        $$('[data-find-clear]', holder).forEach((button) => button.addEventListener('click', () => {
            const name = button.dataset.findClear;
            if (name === 'where') { state.value = ''; district.value = ''; }
            if (name === 'when') { from.value = ''; to.value = ''; month = today.slice(0, 7); }
            if (name === 'pay') { kinds.forEach((radio) => { radio.checked = radio.value === ''; }); min.value = ''; max.value = ''; range = null; }
            changed();
        }));
        closePanels = () => close(false);
        paint();
    }

    /* ----------------------------------------------------------------------
       2. Results that update in place
       ---------------------------------------------------------------------- */

    const region = () => $('[data-results-region]');
    let resultsRequest = null;

    function loadResults(url, push) {
        closePanels();
        closeSort(false);
        rip.close(true);
        // Keyboard users keep their place on the sort control when the results come back.
        const sortFocus = document.activeElement && document.activeElement.closest ? document.activeElement.closest('[data-sort-pick], [data-sort-open]') : null;
        const refocus = sortFocus ? (sortFocus.matches('.so-pick') ? `.so-pick[data-sort-pick="${sortFocus.dataset.sortPick}"]` : '[data-sort-open]') : null;
        const area = region();
        const list = $('[data-list-pane]', area);
        if (list) { list.replaceChildren(app.templateContent('sk-cards')); }
        const count = $('.results-count', area);
        if (count) { count.textContent = 'Loading jobs…'; }
        area.setAttribute('aria-busy', 'true');
        if (resultsRequest) { resultsRequest.abort(); }
        const request = new AbortController();
        resultsRequest = request;

        // Keep the skeleton up for a moment so fast loads don't flicker.
        Promise.all([app.fetchPage(url, request.signal), app.delay(300)]).then(([page]) => {
            const newRegion = $('[data-results-region]', page.doc);
            const newForm = $('[data-job-search]', page.doc);
            if (!newRegion || !newForm) { throw new Error('Unexpected page'); }
            const oldForm = $('[data-job-search]');
            const cats = $('[data-cat-row]', oldForm);
            const left = cats ? cats.scrollLeft : 0;
            region().replaceWith(document.adoptNode(newRegion));
            oldForm.replaceWith(document.adoptNode(newForm));
            initSearch(newForm);
            const row = $('[data-cat-row]', newForm);
            if (row) { row.scrollLeft = left; }
            if (push) { window.history.pushState({ findJobs: true }, '', page.url); }
            rip.start();
            if (!push) { rip.openFromAddress(); }
            if (refocus && $(refocus, newRegion)) { $(refocus, newRegion).focus({ preventScroll: true }); }
            if (calm.matches) { return; }
            $$('[data-job-card]', newRegion).forEach((card, i) => card.animate(
                [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }],
                { duration: 320, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', delay: Math.min(i, 8) * 30, fill: 'backwards' }
            ));
        }).catch((error) => {
            if (error && error.name === 'AbortError') { return; }
            window.location.href = url;
        });
    }

    /* ----------------------------------------------------------------------
       3. The ripping stub
       ---------------------------------------------------------------------- */

    const rip = (() => {
        const EASE = 'cubic-bezier(.45, .05, .2, 1)';
        const PACE = 700; // one rip, in milliseconds
        let split = null;
        let current = null;
        let turn = 0;
        let request = null;
        let pushed = false;

        const part = (name) => $(`[data-${name}]`, split);
        const pane = () => part('detail-pane');
        const paper = () => $('.rip-pane', split);
        const body = () => part('pane-body');
        const bar = () => $('.rip-bar', split);
        const cards = () => $$('[data-job-card]', split);
        const stubOf = (card) => $('.gc-stub', card);
        const linkOf = (card) => $('[data-job-open]', card);
        const rect = (el) => { const r = el.getBoundingClientRect(); return { left: r.left, top: r.top, width: r.width, height: r.height }; };
        const px = (r) => ({ left: `${r.left}px`, top: `${r.top}px`, width: `${r.width}px`, height: `${r.height}px` });
        const done = (animation) => animation.finished.catch(() => {});

        function start() {
            split = $('[data-split]');
            current = null;
            turn += 1;
        }

        // Stops everything that is still moving, so a quick second click starts from a tidy page.
        function clean() {
            $$('.rip-ghost').forEach((ghost) => ghost.remove());
            [pane(), paper(), body(), bar(), ...cards(), ...cards().map(stubOf)].forEach((el) => el.getAnimations().forEach((animation) => {
                if (!(animation instanceof CSSTransition)) { animation.cancel(); }
            }));
            cards().forEach((card) => {
                card.classList.remove('is-back');
                if (card !== current) { mark(card, false); }
            });
            paper().style.visibility = '';
        }

        function mark(card, on) {
            card.classList.toggle('is-ripped', on);
            if (on) { linkOf(card).setAttribute('aria-current', 'true'); } else { linkOf(card).removeAttribute('aria-current'); }
        }

        // The layout changes in one step, the chosen ticket stays exactly where it is, and the others glide.
        function relayout(card, change, ms) {
            const list = cards();
            const old = new Map(list.map((item) => [item, rect(item)]));
            const y = old.get(card).top;
            change();
            const off = rect(card).top - y;
            if (Math.abs(off) > 0.5) { window.scrollBy({ top: off, behavior: 'instant' }); }
            if (calm.matches) { return; }
            const seen = (r) => r.top < window.innerHeight + 200 && r.top + r.height > -200;
            list.forEach((item) => {
                const a = old.get(item);
                const b = rect(item);
                const dx = a.left - b.left;
                const dy = a.top - b.top;
                if ((Math.abs(dx) > 0.5 || Math.abs(dy) > 0.5) && (seen(a) || seen(b))) {
                    item.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], { duration: ms, easing: EASE });
                }
            });
        }

        // If the details would open mostly below the screen, the page glides up together with the flying stub.
        function glide(to, ms) {
            const stick = parseFloat(getComputedStyle(pane()).top) || 0;
            const seen = Math.min(window.innerHeight, to.top + to.height) - to.top;
            if (seen > to.height * 0.6) { return; }
            const room = document.documentElement.scrollHeight - window.innerHeight - window.scrollY;
            const by = Math.min(to.top - stick, room);
            const y = window.scrollY;
            const began = performance.now();
            let stop = false;
            const halt = () => { stop = true; };
            window.addEventListener('wheel', halt, { once: true, passive: true });
            const step = (now) => {
                if (stop) { return; }
                const t = Math.min(1, (now - began) / ms);
                const eased = t < 0.5 ? 4 * t ** 3 : 1 - ((2 - 2 * t) ** 3) / 2;
                window.scrollTo({ top: y + by * eased, behavior: 'instant' });
                if (t < 1) { requestAnimationFrame(step); } else { window.removeEventListener('wheel', halt); }
            };
            if (ms) { requestAnimationFrame(step); } else { window.scrollTo({ top: y + by, behavior: 'instant' }); }
            to.top -= by;
        }

        function spread(on) {
            split.classList.toggle('is-open', on);
            document.documentElement.classList.toggle('has-rip', on);
            pane().hidden = !on;
        }

        function ghostOf(stub, at) {
            const ghost = make('div', 'rip-ghost');
            const sheet = make('div');
            const skeleton = document.getElementById('rip-skeleton').content.firstElementChild.cloneNode(true);
            const copy = stub.cloneNode(true);
            Object.assign(ghost.style, px(at));
            Object.assign(copy.style, { width: `${stub.offsetWidth}px`, height: `${stub.offsetHeight}px` });
            sheet.append(skeleton, copy);
            ghost.append(sheet);
            document.body.append(ghost);
            return { ghost, copy, skeleton };
        }

        // Fetches the details. Until they arrive the paper shows the skeleton.
        function load(card) {
            const url = linkOf(card).href;
            const mine = turn;
            if (request) { request.abort(); }
            request = new AbortController();
            const state = { detail: null, shown: false };
            const put = () => {
                if (!state.shown || !state.detail || mine !== turn) { return; }
                body().replaceChildren(state.detail);
                body().scrollTop = 0;
                pane().removeAttribute('aria-busy');
                app.initWithin(body());
                if (!calm.matches) { [bar(), body()].forEach((el) => el.animate([{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'ease-out' })); }
            };
            app.fetchPage(url, request.signal).then((page) => {
                const detail = $('[data-job-detail]', page.doc);
                if (!detail) { if (mine === turn) { window.location.href = url; } return; } // taken, closed or logged out: the server says so
                state.detail = document.adoptNode(detail);
                put();
            }).catch((error) => {
                if (error && error.name === 'AbortError') { return; }
                state.detail = app.templateContent('rip-failed');
                put();
            });
            return {
                show: () => {
                    state.shown = true;
                    if (state.detail) { put(); return; }
                    body().replaceChildren(app.templateContent('sk-pane'));
                    pane().setAttribute('aria-busy', 'true');
                },
            };
        }

        // The address names the open job, so a refresh, Back or a copied link opens it again.
        function address(id) {
            window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + (id ? `#job-${id}` : ''));
        }

        function openFromAddress() {
            const id = (window.location.hash.match(/^#job-(\d+)$/) || [])[1];
            if (!id) { return; }
            address(null);
            const card = cards().find((item) => item.dataset.jobCard === id);
            if (card) { open(card, true); }
        }

        function retry() {
            if (current) { load(current).show(); }
        }

        async function open(card, instant = false) {
            if (card === current) { return; }
            const before = current;
            turn += 1;
            const mine = turn;
            const still = () => mine === turn;
            clean();
            current = card;
            const details = load(card);
            const first = !before;

            if (first && narrow.matches) { // Back closes the details on a phone
                window.history.pushState({ findJobs: true, pane: true }, '', window.location.href);
                pushed = true;
            }
            address(card.dataset.jobCard);

            if (instant || calm.matches) {
                if (before) { mark(before, false); }
                if (first) { if (narrow.matches) { spread(true); } else { relayout(card, () => spread(true), 0); glide(rect(pane()), 0); } }
                mark(card, true);
                details.show();
                return;
            }

            // The stub tears...
            const stub = stubOf(card);
            await done(stub.animate([
                { transform: 'none' },
                { transform: 'translate(3px, 1px) rotate(.6deg)', offset: 0.35, easing: 'cubic-bezier(.3, 0, .2, 1)' },
                { transform: 'translate(13px, 5px) rotate(3.2deg)' },
            ], { duration: PACE * 0.26, easing: 'ease-out' }));
            if (!still()) { return; }

            // ...lifts off while the list makes room...
            const flyMs = PACE * 0.74;
            const start = rect(stub);
            const { ghost, copy, skeleton } = ghostOf(stub, start);
            start.left += 13;
            start.top += 5;
            mark(card, true);
            if (before) { // another job was open: its stub goes back to its ticket
                mark(before, false);
                before.classList.add('is-back');
                stubOf(before).animate([{ transform: 'translateX(36px)', opacity: 0 }, { transform: 'none', opacity: 1 }], { duration: flyMs * 0.6, easing: 'cubic-bezier(.2, .7, .2, 1)' });
                [body(), bar()].forEach((el) => el.animate([{ opacity: 1 }, { opacity: 0 }], { duration: flyMs * 0.5, fill: 'forwards' }));
            } else {
                if (narrow.matches) { spread(true); } else { relayout(card, () => spread(true), flyMs); }
                paper().style.visibility = 'hidden';
            }

            // ...and opens into the details.
            const to = rect(pane());
            if (!before && !narrow.matches) { glide(to, flyMs); }
            skeleton.style.width = `${to.width}px`;
            copy.animate([{ opacity: 1 }, { opacity: 0, offset: 0.4 }, { opacity: 0 }], { duration: flyMs, fill: 'forwards' });
            skeleton.animate([{ opacity: 0 }, { opacity: 0, offset: 0.25 }, { opacity: 1, offset: 0.7 }, { opacity: 1 }], { duration: flyMs, fill: 'both' });
            await done(ghost.animate([{ ...px(start), transform: 'rotate(3.2deg)' }, { ...px(to), transform: 'none' }], { duration: flyMs, easing: EASE, fill: 'forwards' }));
            if (!still()) { return; }
            [body(), bar()].forEach((el) => el.getAnimations().forEach((animation) => animation.cancel()));
            paper().style.visibility = '';
            details.show();
            ghost.remove();
            if (before) { before.classList.remove('is-back'); }
        }

        async function close(instant = false) {
            if (!split || !current) { return; }
            if (request) { request.abort(); request = null; }
            if (pushed && !instant) { pushed = false; window.history.back(); return; } // popstate comes back here
            pushed = false;
            address(null);
            turn += 1;
            const mine = turn;
            const card = current;
            clean();
            current = null;

            if (instant || calm.matches || !card.isConnected) {
                if (card.isConnected && !instant && !narrow.matches) { relayout(card, () => spread(false), 0); } else { spread(false); }
                mark(card, false);
                if (!instant) { linkOf(card).focus({ preventScroll: true }); }
                return;
            }

            const from = rect(pane());
            const stub = stubOf(card);
            const flyMs = PACE * 0.7;
            const { ghost, copy, skeleton } = ghostOf(stub, from);
            card.classList.add('is-back');
            if (narrow.matches) { spread(false); } else { relayout(card, () => spread(false), flyMs); }
            const to = rect(stub);
            const glide = new DOMMatrix(getComputedStyle(card).transform); // aim at where the ticket will rest
            to.left -= glide.m41;
            to.top -= glide.m42;
            linkOf(card).focus({ preventScroll: true });
            skeleton.style.width = `${from.width}px`;
            skeleton.animate([{ opacity: 1 }, { opacity: 0, offset: 0.5 }, { opacity: 0 }], { duration: flyMs, fill: 'both' });
            copy.animate([{ opacity: 0 }, { opacity: 0, offset: 0.55 }, { opacity: 1 }], { duration: flyMs, fill: 'both' });
            await done(ghost.animate([px(from), px(to)], { duration: flyMs, easing: EASE, fill: 'forwards' }));
            if (mine !== turn) { return; }
            mark(card, false);
            card.classList.remove('is-back');
            ghost.remove();
        }

        return { start, open, openFromAddress, retry, close, isOpen: () => current !== null, forget: () => { pushed = false; } };
    })();

    /* ----------------------------------------------------------------------
       4. Sort: a row of four on computers and tablets, a small ticket with a
          list on phones. Both set the plain list (#sort) and search again.
       ---------------------------------------------------------------------- */

    let sortOpen = null;

    function closeSort(focus) {
        if (!sortOpen) {
            return;
        }
        const box = sortOpen;
        sortOpen = null;
        $('[data-sort-list]', box).hidden = true;
        $('[data-sort-back]', box).hidden = true;
        $('[data-sort-open]', box).setAttribute('aria-expanded', 'false');
        if (focus) { $('[data-sort-open]', box).focus({ preventScroll: true }); }
    }

    function openSort(button) {
        const box = button.closest('.so-tk');
        closePanels();
        sortOpen = box;
        $('[data-sort-list]', box).hidden = false;
        $('[data-sort-back]', box).hidden = false;
        button.setAttribute('aria-expanded', 'true');
        const options = $$('[role="option"]', box);
        (options.find((o) => o.getAttribute('aria-selected') === 'true') || options[0]).focus({ preventScroll: true });
    }

    function chooseSort(value) {
        const select = $('#sort');
        closeSort(true);
        if (!select || select.value === value) {
            return;
        }
        select.value = value;
        // The choice shows at once; the server's answer replaces it a moment later.
        $$('.so-pick').forEach((pick) => {
            pick.setAttribute('aria-checked', String(pick.dataset.sortPick === value));
            pick.tabIndex = pick.dataset.sortPick === value ? 0 : -1;
        });
        $$('.so-opt').forEach((option) => option.setAttribute('aria-selected', String(option.dataset.sortPick === value)));
        if ($('.so-val b')) { $('.so-val b').textContent = select.selectedOptions[0].textContent; }
        select.form.requestSubmit();
    }

    document.addEventListener('keydown', (event) => {
        const target = event.target.closest ? event.target : null;
        if (!target) {
            return;
        }
        // The phone list: arrows move, Esc closes, Tab leaves it.
        if (sortOpen && target.closest('[data-sort-list]')) {
            const options = $$('[role="option"]', sortOpen);
            const at = options.indexOf(document.activeElement);
            const go = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: options.length - 1 }[event.key];
            if (go !== undefined) { event.preventDefault(); options[(go + options.length) % options.length].focus(); }
            if (event.key === 'Escape') { event.preventDefault(); closeSort(true); }
            if (event.key === 'Tab') { closeSort(false); }
            return;
        }
        if (target.closest('[data-sort-open]') && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            openSort(target.closest('[data-sort-open]'));
            return;
        }
        // The row: arrows move along it and choose, like radio buttons.
        const pick = target.closest('.so-pick');
        if (pick) {
            const picks = $$('.so-pick');
            const i = picks.indexOf(pick);
            const go = { ArrowRight: i + 1, ArrowDown: i + 1, ArrowLeft: i - 1, ArrowUp: i - 1 }[event.key];
            if (go !== undefined) {
                event.preventDefault();
                const next = picks[(go + picks.length) % picks.length];
                next.focus();
                chooseSort(next.dataset.sortPick);
            }
        }
    });

    document.addEventListener('pointerdown', (event) => {
        if (sortOpen && !sortOpen.contains(event.target)) { closeSort(false); }
    });
    window.matchMedia('(max-width: 640px)').addEventListener('change', () => closeSort(false));

    /* ----------------------------------------------------------------------
       Wiring
       ---------------------------------------------------------------------- */

    document.addEventListener('submit', (event) => {
        if (event.target.matches && event.target.matches('[data-job-search]')) {
            event.preventDefault();
            loadResults(searchUrl(event.target), true);
        }
    });

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-find-sort]')) { event.target.form.requestSubmit(); }
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || !app.isPlainClick(event)) { return; }
        const pick = event.target.closest('[data-sort-pick]');
        if (pick) { chooseSort(pick.dataset.sortPick); return; }
        const opener = event.target.closest('[data-sort-open]');
        if (opener) { if (sortOpen) { closeSort(true); } else { openSort(opener); } return; }
        if (event.target.closest('[data-sort-back]')) { closeSort(true); return; }
        const nav = event.target.closest('[data-job-nav], [data-results-region] .pagination a');
        if (nav) {
            event.preventDefault();
            loadResults(nav.href, true);
            return;
        }
        if (event.target.closest('[data-pane-retry]')) { rip.retry(); return; }
        if (event.target.closest('[data-pane-close]')) {
            rip.close();
            return;
        }
        const card = event.target.closest('[data-job-card]');
        if (card) {
            event.preventDefault();
            rip.open(card);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !event.defaultPrevented && rip.isOpen() && !$('dialog[open]')) { rip.close(); }
    });

    // Crossing between the phone and the computer layout while a job is open.
    narrow.addEventListener('change', () => rip.close(true));

    window.history.replaceState({ findJobs: true }, '', window.location.href);
    window.addEventListener('popstate', () => {
        if (rip.isOpen() && narrow.matches) {
            rip.forget();
            rip.close();
            return;
        }
        loadResults(window.location.href, false);
    });

    initSearch($('[data-job-search]'));
    rip.start();
    rip.openFromAddress();
})();
