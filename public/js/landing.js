/**
 * The torn piece of the Log in / Sign up ticket arrives on the next page and becomes its green stub.
 *
 * gate.js leaves a short note in sessionStorage: where the ticket was and what was printed on the piece (never a
 * password). This file runs in the <head>, before anything is drawn, so there is no flash between the two pages.
 * On pages without a stub the piece simply falls away. Without a note, or with animations off, it does nothing.
 */
(() => {
    'use strict';

    const EASE = 'cubic-bezier(.55, .05, .2, 1)';
    let note = null;
    try {
        note = JSON.parse(sessionStorage.getItem('gig-torn'));
        sessionStorage.removeItem('gig-torn');
    } catch (error) {
        return;
    }
    if (!note || Date.now() - note.at > 8000 || note.w !== window.innerWidth || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const root = document.documentElement;
    const make = (className, parent) => {
        const el = document.createElement('div');
        el.className = className;
        if (parent) { parent.append(el); }
        return el;
    };
    const px = (r) => ({ left: `${r.left}px`, top: `${r.top}px`, width: `${r.width}px`, height: `${r.height}px` });
    const rect = (el) => { const r = el.getBoundingClientRect(); return { left: r.left, top: r.top, width: r.width, height: r.height }; };
    const done = (animation) => animation.finished.catch(() => {});

    // The page as it was left: its light, the white part of the ticket, and the torn piece.
    root.classList.add('is-landing-page');
    const layer = make('landing auth-body');
    layer.dataset.time = note.time;
    const gate = make('gate is-torn', layer);
    gate.dataset.show = note.show;
    Object.assign(gate.style, px(note.gate));
    const flip = make('gate-flip', gate);
    make('gate-shadow', flip);
    const face = make('gate-face is-active', flip);
    face.dataset.face = note.show;
    face.dataset.side = note.side;
    face.style.height = '100%';
    const sheet = make('gate-sheet', face);
    make('gate-stub', sheet);
    make('gate-card', sheet);

    const turns = note.way === 'left';
    const ghost = make(turns ? 'ghost ghost-turns' : 'ghost ghost-stub');
    if (note.way === 'up') { ghost.classList.add('is-up'); }
    Object.assign(ghost.style, px(note.piece), { transformOrigin: note.origin, transform: note.hold });
    const turn = turns ? make('ghost-turn', ghost) : null;
    const front = turns ? make('ghost-face ghost-front', turn) : null;
    const copy = make('ghost-copy', front || ghost);
    copy.innerHTML = note.html;
    copy.dataset.side = note.side; // the stub's own sizes
    Object.assign(copy.style, { width: `${note.piece.width}px`, height: `${note.piece.height}px` });
    root.append(layer, ghost);

    const end = () => {
        root.classList.remove('is-landing-page');
        layer.remove();
        ghost.remove();
    };
    const safety = window.setTimeout(end, 6000);

    const fall = async () => {
        const away = { left: 'translate(-150px, 70px) rotate(-13deg)', right: 'translate(150px, 70px) rotate(13deg)', up: 'translate(-18px, -120px) rotate(-7deg)' }[note.way];
        await done(ghost.animate([{ transform: note.hold, opacity: 1 }, { transform: away, opacity: 0 }], { duration: 420, easing: 'cubic-bezier(.5, 0, .8, .5)', fill: 'forwards' }));
    };

    // Turns over on the way: the torn right edge swings round in front and comes to rest on the left.
    const land = async (slip, to, timing) => {
        const back = make('ghost-face ghost-back', turn);
        const twin = slip.cloneNode(true);
        twin.removeAttribute('data-stub');
        twin.querySelector('.slip-in').style.width = `${to.width}px`;
        back.append(twin);
        turn.animate([{ transform: 'rotateY(0deg)' }, { transform: 'rotateY(-180deg)' }], timing);
        front.animate([{ visibility: 'visible' }, { visibility: 'visible', offset: 0.5 }, { visibility: 'hidden', offset: 0.5 }, { visibility: 'hidden' }], timing);
        back.animate([{ visibility: 'hidden' }, { visibility: 'hidden', offset: 0.5 }, { visibility: 'visible', offset: 0.5 }, { visibility: 'visible' }], timing);
        await done(ghost.animate([{ ...px(note.piece), transform: note.hold }, { ...px(to), transform: 'none' }], timing));
    };

    // Torn side already matches: it flies flat, and the spark goes ahead to its new place.
    const slide = async (slip, to, timing) => {
        const star = slip.querySelector('.slip-spark');
        const spark = star.cloneNode(true);
        const at = (a, b) => ({ left: `${a.left - b.left}px`, top: `${a.top - b.top}px`, width: `${a.width}px`, height: `${a.width}px` });
        spark.setAttribute('class', 'ghost-spark');
        ghost.append(spark);
        copy.animate([{ opacity: 1 }, { opacity: 0, offset: 0.4 }, { opacity: 0 }], { duration: timing.duration, fill: 'forwards' });
        spark.animate([note.spark.width ? at(note.spark, note.piece) : { left: '24px', top: '70px', width: '0px', height: '0px' }, at(rect(star), to)], timing);
        const flight = ghost.animate([{ ...px(note.piece), transform: note.hold }, { ...px(to), transform: 'none' }], timing);
        await new Promise((ok) => { window.setTimeout(ok, timing.duration * 0.69); });
        root.classList.remove('is-landing-page');
        slip.classList.add('is-landing');
        slip.querySelector('.slip-in').animate([{ opacity: 0, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: timing.duration * 0.47, easing: 'ease-out', fill: 'backwards' });
        await done(flight);
        slip.classList.remove('is-landing');
    };

    const start = async () => {
        const slip = document.querySelector('[data-stub]');
        layer.animate([{ opacity: 1 }, { opacity: 0 }], { duration: note.fly * 0.46, easing: 'ease', fill: 'forwards' });
        if (slip) {
            const timing = { duration: note.fly, easing: EASE, fill: 'forwards' };
            await (turns ? land : slide)(slip, rect(slip), timing);
        } else {
            await fall();
        }
        window.clearTimeout(safety);
        end();
    };

    document.addEventListener('DOMContentLoaded', () => {
        requestAnimationFrame(() => requestAnimationFrame(() => { start().catch(end); }));
    });
    // Coming back to this page later must never show a half-finished flight.
    window.addEventListener('pagehide', end);
})();
