/**
 * The town on the homepage: shop lights come on and palm trees sway where the mouse passes.
 * Decoration only. Without this file the page looks the same and stays still.
 */
(() => {
    'use strict';

    const stage = document.querySelector('.landing-stage');
    const town = stage && stage.querySelector('.town');
    if (!town) {
        return;
    }

    const still = window.matchMedia('(prefers-reduced-motion: reduce)');
    const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));
    const read = (el) => ({ el, x: Number(el.dataset.x), y: Number(el.dataset.y) });
    const lamps = [...town.querySelectorAll('.lamp')].map((el) => ({ ...read(el), reach: 95 + Math.random() * 75, until: 0, on: false }));
    const palms = [...town.querySelectorAll('.palm')].map((el) => ({ ...read(el), angle: 0, speed: 0 }));
    let mouse = null; // in town units: 2000 across, 420 down
    let last = 0;
    let frame = 0;

    // Every shop near this spot stays lit for a moment.
    const touch = (x, y, now) => lamps.forEach((lamp) => {
        const dx = x - lamp.x;
        const dy = (y - lamp.y) * 0.55;
        if (dx * dx + dy * dy < lamp.reach * lamp.reach) {
            lamp.until = now + 600 + lamp.reach * 9;
        }
    });

    const light = (now) => {
        if (mouse) {
            touch(mouse.x, mouse.y, now);
        }
        lamps.forEach((lamp) => {
            const on = now < lamp.until;
            if (on !== lamp.on) {
                lamp.on = on;
                lamp.el.classList.toggle('is-on', on);
            }
        });
        return lamps.some((lamp) => lamp.on);
    };

    // A palm is a spring: pushed by the mouse, it swings back and settles.
    const sway = (dt) => palms.reduce((busy, palm) => {
        if (Math.abs(palm.angle) < 0.02 && Math.abs(palm.speed) < 0.2) {
            return busy;
        }
        palm.speed += (-70 * palm.angle - 4.2 * palm.speed) * dt;
        palm.angle = clamp(palm.angle + palm.speed * dt, -8, 8);
        palm.el.setAttribute('transform', `rotate(${palm.angle.toFixed(2)} ${palm.x} ${palm.y})`);
        return true;
    }, false);

    // Runs only while something is lit or swaying, then rests.
    const tick = (now) => {
        const dt = Math.min(0.05, Math.max(0, now - last) / 1000);
        last = now;
        const lit = light(now);
        const swaying = sway(dt);
        frame = lit || swaying ? requestAnimationFrame(tick) : 0;
    };

    const move = (event) => {
        const area = town.getBoundingClientRect();
        if (!area.width) {
            return;
        }
        const unit = 2000 / area.width;
        const next = { x: (event.clientX - area.left) * unit, y: Math.max(150, (event.clientY - area.top) * unit) };
        const now = performance.now();
        const from = mouse || next;
        const moved = next.x - from.x;
        // Steps in between, so a fast mouse still lights every shop it passes.
        [0.25, 0.5, 0.75, 1].forEach((t) => touch(from.x + moved * t, from.y + (next.y - from.y) * t, now));
        if (!still.matches) {
            palms.forEach((palm) => {
                const near = 1 - Math.abs(next.x - palm.x) / 150;
                if (near > 0) {
                    palm.speed += clamp(moved, -50, 50) * near * 0.75;
                }
            });
        }
        mouse = next;
        if (!frame) {
            last = now;
            frame = requestAnimationFrame(tick);
        }
    };

    stage.addEventListener('pointermove', move, { passive: true });
    stage.addEventListener('pointerdown', move, { passive: true });
    ['pointerleave', 'pointercancel'].forEach((type) => stage.addEventListener(type, () => { mouse = null; }));
})();
