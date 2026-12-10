/**
 * The Log in / Sign up ticket.
 *
 *   1. Flip:  Log in and Sign up are the two sides of one ticket. It turns over and grows to fit.
 *   2. Boxes: show password, Caps Lock warning, password checklist, checks while typing.
 *   3. Steps: Sign up in two short steps, and the ticket fills itself in.
 *   4. Send:  wrong details are shown under their box and nothing typed is lost. When the server
 *             accepts, the ticket tears and the piece flies to the next page (landing.js).
 *
 * The server checks everything again. Without this file the two sides are two normal pages.
 */
(() => {
    'use strict';

    const gate = document.querySelector('[data-gate]');
    const app = window.GigApp;
    try { sessionStorage.removeItem('gig-torn'); } catch (error) { /* storage is off: the piece just won't fly */ }
    if (!gate || !app) {
        return;
    }

    const one = (selector, root = gate) => root.querySelector(selector);
    const all = (selector, root = gate) => [...root.querySelectorAll(selector)];
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
    const phone = window.matchMedia('(max-width: 860px)');
    const mouse = window.matchMedia('(hover: hover)');
    const rect = (el) => { const r = el.getBoundingClientRect(); return { left: r.left, top: r.top, width: r.width, height: r.height }; };
    const TEAR = 520; // milliseconds
    const FLY = 930;

    gate.classList.add('is-live');

    /* ----------------------------------------------------------------------
       1. Flip
       ---------------------------------------------------------------------- */

    const FLIP = 600;
    const EASE = 'cubic-bezier(.62, .04, .22, 1)';
    const flip = one('.gate-flip');
    const faces = Object.fromEntries(all('.gate-face').map((el) => [el.dataset.face, { el, fit: one('.gate-fit', el) }]));
    let shown = one('.gate-face.is-active').dataset.face;
    let moving = false;
    let busy = false;

    const rest = (name) => {
        if (gate.dataset.show !== 'plain') { gate.dataset.show = name; }
        Object.entries(faces).forEach(([key, face]) => {
            face.el.hidden = false;
            face.el.classList.toggle('is-active', key === name);
            face.el.inert = key !== name;
            face.el.style.transform = '';
            face.fit.style.width = '';
        });
    };
    const size = (name) => {
        rest(name);
        return { w: gate.offsetWidth, h: gate.offsetHeight, fit: faces[name].fit.offsetWidth };
    };
    const px = (s) => ({ width: `${s.w}px`, height: `${s.h}px` });

    // Opens or closes a part of the form. The part itself unfolds, and the ticket simply follows its height.
    const folds = new Map();
    const fold = (part, open) => {
        const now = part.hidden ? 0 : part.offsetHeight;
        const fade = part.hidden ? 0 : Number(getComputedStyle(part).opacity);
        if (folds.has(part)) { folds.get(part).cancel(); }
        folds.delete(part);
        part.hidden = false;
        const full = part.offsetHeight;
        const end = () => { folds.delete(part); part.classList.remove('is-folding'); part.hidden = !open; };
        if (calm.matches || now === (open ? full : 0)) { end(); return; }
        part.classList.add('is-folding');
        const run = part.animate(
            [{ height: `${now}px`, opacity: fade }, { height: `${open ? full : 0}px`, opacity: open ? 1 : 0 }],
            { duration: FLIP * 0.45, easing: EASE, fill: 'both' }
        );
        folds.set(part, run);
        run.onfinish = () => { if (folds.get(part) === run) { run.cancel(); end(); } };
    };

    const focusFirst = (root) => {
        // The first box that can be seen. Not on phones, where it would open the keyboard over the page.
        const first = mouse.matches && all('.form-input', root).find((input) => input.getClientRects().length > 0);
        if (first) { first.focus({ preventScroll: true }); }
    };

    const show = async (name) => {
        if (moving || !faces[name] || name === shown) { return; }
        folds.forEach((run) => run.finish());
        const a = faces[shown];
        const b = faces[name];
        const was = shown;
        shown = name;
        document.title = b.el.dataset.title;
        if (calm.matches) { rest(name); focusFirst(b.el); return; }
        moving = true;
        const end = size(name);
        const start = size(was);
        a.fit.style.width = `${start.fit}px`;
        b.fit.style.width = `${end.fit}px`;
        b.el.style.transform = 'rotateY(180deg)';
        a.el.inert = true;
        gate.classList.add('is-moving');
        if (window.scrollY > 0) { window.scrollTo({ top: 0, behavior: 'smooth' }); }

        const turn = name === 'signup' ? -1 : 1;
        const timing = { duration: FLIP, easing: EASE, fill: 'both' };
        const runs = [
            flip.animate([{ transform: 'scale(1) rotateY(0deg)' }, { transform: `scale(.95) rotateY(${90 * turn}deg)` }, { transform: `scale(1) rotateY(${180 * turn}deg)` }], timing),
            gate.animate([px(start), px(end)], timing),
            a.el.animate([{ visibility: 'visible' }, { visibility: 'visible', offset: 0.5 }, { visibility: 'hidden', offset: 0.5 }, { visibility: 'hidden' }], timing),
            b.el.animate([{ visibility: 'hidden' }, { visibility: 'hidden', offset: 0.5 }, { visibility: 'visible', offset: 0.5 }, { visibility: 'visible' }], timing),
        ];
        await Promise.all(runs.map((run) => run.finished.catch(() => {})));
        gate.classList.remove('is-moving');
        rest(name);
        runs.forEach((run) => run.cancel());
        moving = false;
        focusFirst(b.el);
        follow(); // the Back button may have been pressed while it was turning
    };

    // Shows the side that belongs to the address.
    const follow = () => {
        const wanted = Object.values(faces).find((face) => face.el.dataset.path === window.location.pathname);
        if (wanted) { show(wanted.el.dataset.face); }
    };

    gate.addEventListener('click', (event) => {
        const link = event.target.closest('[data-flip]');
        if (!link || !app.isPlainClick(event) || !faces[link.dataset.flip]) { return; }
        event.preventDefault();
        if (moving || busy) { return; }
        window.history.pushState(null, '', link.href);
        show(link.dataset.flip);
    });
    window.addEventListener('popstate', follow);

    rest(shown);

    /* ----------------------------------------------------------------------
       2. Boxes
       ---------------------------------------------------------------------- */

    // The same three rules the server uses (AppServiceProvider).
    const RULES = [(v) => [...v].length >= 8, (v) => /\p{L}/u.test(v), (v) => /\p{N}/u.test(v)];
    const signup = one('[data-face="signup"] form');
    const role = () => one('[name="role"]:checked', signup);
    const business = () => role().value === 'contract_entity' && one('[name="entity_type"]:checked', signup).value === 'business';
    const newPassword = (b) => one('[data-check="new-password"]', b.form).value;
    const CHECK = {
        'email': (v) => (/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.trim()) ? '' : 'Enter a valid email, for example name@example.com.'),
        'name': (v) => (v.trim() ? '' : 'Enter your full name.'),
        'organisation': (v) => (business() && !v.trim() ? 'Enter the organisation name for a business account.' : ''),
        'phone': (v) => (/^(\+?60|0)1[0-9]-?[0-9]{7,8}$/.test(v.replace(/ /g, '')) ? '' : 'Enter a Malaysian mobile number, for example 012-3456789.'),
        'new-password': (v) => (RULES.every((test) => test(v)) ? '' : 'Use at least 8 characters, with a letter and a number.'),
        'again': (v, b) => (v && v === newPassword(b) ? '' : 'The passwords do not match.'),
    };

    const boxes = all('[data-field]').map((field) => {
        const input = one('input', field);
        const group = field.closest('.form-group');
        const note = one('[data-note]', group);
        return { field, input, note, eye: one('[data-eye]', field), caps: one('[data-caps]', group), form: input.form, check: input.dataset.check || '', open: !note.hidden };
    });
    const boxIn = (form, name) => boxes.find((b) => b.form === form && b.input.name === name);

    const mark = (b, state, text = '') => {
        b.field.dataset.state = state;
        b.input.classList.toggle('is-invalid', state === 'bad');
        b.input.setAttribute('aria-invalid', String(state === 'bad'));
        const open = state === 'bad' && text !== '';
        if (open) { b.note.firstElementChild.textContent = text; }
        if (open !== b.open) { b.open = open; fold(b.note, open); }
    };
    const wrong = (b) => (CHECK[b.check] ? CHECK[b.check](b.input.value, b) : (b.input.required && !b.input.value ? 'Enter your password.' : ''));
    const complain = (b) => mark(b, 'bad', b.check === 'new-password' ? '' : wrong(b)); // the checklist already says it
    const check = (b, strict) => {
        if (!CHECK[b.check]) { if (b.field.dataset.state === 'bad') { mark(b, ''); } return; }
        if (!wrong(b)) { mark(b, b.input.value ? 'ok' : ''); return; }
        if (strict && (b.input.value || b.check === 'name')) { complain(b); return; }
        if (b.field.dataset.state !== 'bad') { mark(b, ''); }
    };

    boxes.forEach((b) => {
        b.input.addEventListener('input', () => {
            check(b, b.field.dataset.state === 'bad');
            if (b.check === 'new-password') {
                const list = one('[data-rules]', b.form);
                if (list) { RULES.forEach((test, i) => list.children[i].classList.toggle('is-ok', test(b.input.value))); }
                const again = boxes.find((x) => x.form === b.form && x.check === 'again');
                if (again && again.input.value) { check(again, true); }
            }
            // A wrong email or password is shown under Email. Typing either one again takes the message away.
            if (b.form.contains(one('[data-face="login"] [name="password"]')) && b.input.name === 'password') { check(boxIn(b.form, 'email'), false); }
        });
        b.input.addEventListener('blur', () => { if (b.input.value && b.field.dataset.state !== 'bad') { check(b, true); } });

        if (b.eye) {
            b.eye.addEventListener('click', () => {
                const open = b.input.type === 'password';
                b.input.type = open ? 'text' : 'password';
                b.eye.setAttribute('aria-pressed', String(open));
                b.eye.setAttribute('aria-label', open ? 'Hide password' : 'Show password');
            });
        }
        if (b.caps) {
            let on = false;
            const caps = (state) => { if (state !== on) { on = state; fold(b.caps, state); } };
            ['keydown', 'keyup'].forEach((type) => b.input.addEventListener(type, (event) => { if (event.getModifierState) { caps(event.getModifierState('CapsLock')); } }));
            b.input.addEventListener('blur', () => caps(false));
        }
    });

    /* ----------------------------------------------------------------------
       3. Two short steps, and the ticket that fills itself in
       ---------------------------------------------------------------------- */

    const partOf = (b) => { const part = b.input.closest('[data-step-part]'); return part ? Number(part.dataset.stepPart) : 0; };

    const goStep = async (n, focus = true) => {
        if (Number(signup.dataset.step) === n) { return; }
        const from = signup.offsetHeight;
        const way = n > Number(signup.dataset.step) ? 1 : -1;
        const part = one(`[data-step-part="${n}"]`, signup);
        signup.dataset.step = n;
        one('[data-step-label]', signup).textContent = `Step ${n} of 2`;
        if (!calm.matches) {
            signup.classList.add('is-folding');
            const grow = signup.animate([{ height: `${from}px` }, { height: `${signup.offsetHeight}px` }], { duration: 320, easing: 'cubic-bezier(.4, 0, .2, 1)' });
            part.animate([{ opacity: 0, transform: `translateX(${36 * way}px)` }, { opacity: 1, transform: 'none' }], { duration: 320, easing: 'cubic-bezier(.2, .7, .2, 1)' });
            await grow.finished.catch(() => {});
            signup.classList.remove('is-folding');
        }
        if (focus) { focusFirst(part); }
    };

    if (signup) {
        const section = one('[data-role-section]', signup);
        const print = Object.fromEntries(all('[data-print]').map((el) => [el.dataset.print, el]));
        const put = (key, text) => {
            print[key].textContent = text;
            print[key].parentElement.classList.toggle('is-filled', text !== '');
        };
        const fill = () => {
            const firm = business() ? boxIn(signup, 'organisation_name').input.value.trim() : '';
            put('name', boxIn(signup, 'name').input.value.trim());
            put('role', role().dataset.role);
            put('for', firm);
            print.for.parentElement.hidden = firm === '';
        };
        const next = () => {
            const missing = boxes.find((b) => b.form === signup && partOf(b) === 1 && wrong(b));
            if (!missing) { goStep(2); return; }
            complain(missing);
            missing.input.focus({ preventScroll: true });
        };
        one('[data-step-next]', signup).addEventListener('click', next);
        one('[data-step-back]', signup).addEventListener('click', () => goStep(1));
        one('[data-step-part="1"]', signup).addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && event.target.matches('.form-input')) { event.preventDefault(); next(); }
        });
        signup.addEventListener('input', fill);
        signup.addEventListener('change', (event) => {
            fill();
            if (event.target.name === 'role') {
                const open = role().value === 'contract_entity';
                if (section.hidden === open || section.classList.contains('is-folding')) { fold(section, open); }
            }
            if (['role', 'entity_type'].includes(event.target.name)) { check(boxIn(signup, 'organisation_name'), false); if (!wrong(boxIn(signup, 'organisation_name'))) { mark(boxIn(signup, 'organisation_name'), ''); } }
        });
        section.hidden = role().value !== 'contract_entity'; // the browser may have put back an earlier choice
        fill();
    }

    /* ----------------------------------------------------------------------
       4. Send, tear and leave
       ---------------------------------------------------------------------- */

    const post = (form) => fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    });

    const alertBox = (form, text) => {
        const el = one('[data-gate-alert]', form);
        el.textContent = text;
        el.hidden = text === '';
    };

    // Tears the stub off and hands it over to the next page (landing.js). Never keeps anything that was typed, apart
    // from the name and role printed on the ticket, and the next page throws it away as soon as it opens.
    const tear = async () => {
        const face = faces[shown].el;
        const piece = one('.gate-stub', face);
        if (piece.getBoundingClientRect().bottom < 60) { window.scrollTo({ top: 0, behavior: 'smooth' }); await app.delay(320); }
        const way = phone.matches ? 'up' : face.dataset.side;
        const [nudge, hold, origin] = {
            left: ['translate(-9px, 3px) rotate(-1.2deg)', 'translate(-34px, 12px) rotate(-4deg)', '100% 100%'],
            right: ['translate(9px, 3px) rotate(1.2deg)', 'translate(34px, 12px) rotate(4deg)', '0 100%'],
            up: ['translate(-3px, -8px) rotate(-.8deg)', 'translate(-5px, -18px) rotate(-2.4deg)', '100% 100%'],
        }[way];
        const spark = one('.stub-spark', piece);
        const note = {
            at: 0, way, hold, origin, fly: FLY, w: window.innerWidth, h: window.innerHeight,
            time: document.body.dataset.time, side: face.dataset.side, show: gate.dataset.show,
            gate: rect(gate), piece: rect(piece), spark: rect(spark), html: piece.innerHTML,
        };
        gate.classList.add('is-torn');
        piece.style.transformOrigin = origin;
        one('.gate-fit', face).animate([{ opacity: 1 }, { opacity: 0 }], { duration: TEAR, easing: 'ease-in', fill: 'forwards' });
        await piece.animate(
            [{ transform: 'none', easing: 'cubic-bezier(.3, 0, .4, 1)' }, { transform: nudge, offset: 0.5, easing: 'cubic-bezier(.3, 0, .3, 1)' }, { transform: hold }],
            { duration: TEAR, fill: 'forwards' }
        ).finished.catch(() => {});
        note.at = Date.now();
        try { sessionStorage.setItem('gig-torn', JSON.stringify(note)); } catch (error) { /* it just won't fly */ }
    };

    const leave = async (url) => {
        if (!calm.matches) {
            try { await tear(); } catch (error) { /* never keep anyone from their account */ }
        }
        window.location.assign(url);
    };

    const showErrors = async (form, errors) => {
        const bad = Object.entries(errors).map(([name, texts]) => [boxIn(form, name), texts[0]]).filter(([b]) => b);
        if (!bad.length) { alertBox(form, Object.values(errors)[0][0]); return; }
        const first = bad.map(([b]) => b).sort((a, b) => boxes.indexOf(a) - boxes.indexOf(b))[0];
        if (form === signup) { await goStep(partOf(first), false); }
        bad.forEach(([b, text]) => mark(b, 'bad', text));
        first.input.focus({ preventScroll: true });
    };

    const send = async (form) => {
        let response = await post(form);
        if (response.status === 419) { // the page was open too long: fetch a new key and try once more
            const page = await app.fetchPage(window.location.href);
            const token = page.doc.querySelector('input[name="_token"]').value;
            document.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = token; });
            response = await post(form);
        }
        if (response.status === 422) {
            await showErrors(form, (await response.json()).errors);
            return false;
        }
        if (response.status === 429) {
            const wait = Number(response.headers.get('Retry-After')) || 60;
            await showErrors(form, { email: [`Too many attempts. Please wait ${wait} seconds and try again.`] });
            return false;
        }
        if (!response.ok) { throw new Error(`HTTP ${response.status}`); }
        const answer = await response.json().catch(() => ({}));
        await leave(answer.redirect || gate.dataset.home);
        return true;
    };

    all('form').forEach((form) => {
        form.noValidate = true;
        form.addEventListener('submit', async (event) => {
            const bad = boxes.find((b) => b.form === form && wrong(b));
            if (bad || busy || moving) {
                event.preventDefault();
                if (bad && !busy && !moving) {
                    if (form === signup) { await goStep(partOf(bad), false); }
                    complain(bad);
                    bad.input.focus({ preventScroll: true });
                }
                return;
            }
            if (!form.hasAttribute('data-gate-form')) { return; } // the password pages send normally
            event.preventDefault();
            busy = true;
            alertBox(form, '');
            const button = one('[type="submit"]', form);
            const words = button.textContent;
            button.textContent = form.dataset.busyLabel;
            button.setAttribute('aria-busy', 'true');
            const gone = await send(form).catch(() => { alertBox(form, 'The server could not be reached. Your entries have been kept. Please check your connection and try again.'); return false; });
            if (gone) { return; }
            button.textContent = words;
            button.removeAttribute('aria-busy');
            busy = false;
        });
    });

    // Coming back with the Back button after logging in: the ticket is already torn, so ask the server what to show.
    window.addEventListener('pageshow', (event) => { if (event.persisted && busy) { window.location.reload(); } });
})();
