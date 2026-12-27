// The landing page's motion. The page is complete without this file: it only adds a short opening, reveals on scroll and a
// slow parallax, all with transform and opacity, and none of it when the visitor has asked for reduced motion.
import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { arrive, arriveEach } from './motion.js';

gsap.registerPlugin(ScrollTrigger);

const root = document.documentElement;
const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const input = document.getElementById('lp-q');

// The placeholder shows what people look up, one at a time, until the visitor focuses or types. Never when motion is reduced.
if (input && !reduce) {
    let examples = [];
    try { examples = JSON.parse(input.dataset.examples || '[]'); } catch (e) { examples = []; }
    let i = 0;
    const timer = examples.length > 1 ? window.setInterval(() => {
        if (document.activeElement === input || input.value !== '') return;
        i = (i + 1) % examples.length;
        input.placeholder = examples[i];
    }, 3600) : null;
    input.addEventListener('input', () => { if (timer && input.value !== '') window.clearInterval(timer); }, { once: true });
}

// The story homepage (a version the official account can choose, owner 2026-12-26).
// The hero's picture side moves through three compositions (the market photograph, the library beside it, Knowledge, Tools and Connections).
// The words and the search never move. Nothing changes by itself when the visitor has asked for reduced motion; the buttons still work.
const hd = document.querySelector('[data-hd]');
if (hd) {
    const order = ['a', 'b', 'c'];
    const scenes = Object.fromEntries(order.map((id) => [id, hd.querySelector(`[data-scene-id="${id}"]`)]));
    const dots = [...hd.querySelectorAll('[data-hd-dot]')];
    const pauseBtn = hd.querySelector('[data-hd-pause]');
    const ctl = hd.querySelector('[data-hd-ctl]');
    const ledger = hd.querySelector('.hd__ledger');
    let current = 'b';
    let timer = null;
    let userPaused = reduce;
    let tl = null;

    const setPaused = (paused) => {
        userPaused = paused;
        if (pauseBtn) {
            pauseBtn.setAttribute('aria-pressed', paused ? 'true' : 'false');
            pauseBtn.setAttribute('aria-label', paused ? 'Play the changing pictures' : 'Pause the changing pictures');
        }
        schedule();
    };

    const enter = (id, instant) => {
        const scene = scenes[id];
        if (!scene) return;
        const parts = {
            a: () => gsap.fromTo(scene.querySelector('img'), { scale: 1.1 }, { scale: 1, duration: 6, ease: 'power1.out' }),
            b: () => {
                gsap.fromTo(scene.querySelector('.hd__photo'), { clipPath: 'inset(0 0 0 100%)' }, { clipPath: 'inset(0 0 0 0%)', duration: 1.2, ease: 'expo.out', clearProps: 'clipPath' });
                gsap.fromTo(scene.querySelector('.hd__stamp'), { scale: 1.6, autoAlpha: 0 }, { scale: 1, autoAlpha: 0.28, duration: 0.5, delay: 0.7, ease: 'power3.in' });
            },
            c: () => gsap.fromTo(scene.querySelectorAll('.hd__tile'), { y: 50, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.9, stagger: 0.12, ease: 'power3.out', clearProps: 'transform,opacity,visibility' }),
        };
        if (!instant && parts[id]) parts[id]();
    };

    const show = (id, instant = false) => {
        if (id === current && !instant) return;
        const from = scenes[current];
        const to = scenes[id];
        if (!to) return;
        if (tl) tl.progress(1);
        order.forEach((k) => scenes[k].classList.toggle('is-on', k === id || (k === current && !instant)));
        hd.dataset.scene = id;
        dots.forEach((d) => d.setAttribute('aria-current', d.dataset.hdDot === id ? 'true' : 'false'));
        current = id;
        if (instant || reduce) {
            order.forEach((k) => scenes[k].classList.toggle('is-on', k === id));
            gsap.set(Object.values(scenes), { clearProps: 'opacity,visibility' });
            return;
        }
        tl = gsap.timeline({ onComplete: () => { if (from && from !== to) from.classList.remove('is-on'); gsap.set(from, { clearProps: 'opacity,visibility' }); } });
        tl.fromTo(to, { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.9, ease: 'power2.inOut' }, 0);
        if (from && from !== to) tl.to(from, { autoAlpha: 0, duration: 0.9, ease: 'power2.inOut' }, 0);
        enter(id, false);
    };

    function schedule() {
        if (timer) { timer.kill(); timer = null; }
        if (userPaused || reduce) return;
        timer = gsap.delayedCall(8, () => {
            show(order[(order.indexOf(current) + 1) % order.length]);
            schedule();
        });
    }

    // The scenes are layered only once the script is running, so a visitor without it sees the finished, still composition.
    hd.classList.add('hd--live');
    scenes[current].classList.add('is-on');
    if (ctl) ctl.hidden = false;
    dots.forEach((d) => d.addEventListener('click', () => { setPaused(true); show(d.dataset.hdDot); }));
    if (pauseBtn) pauseBtn.addEventListener('click', () => setPaused(!userPaused));
    // Anyone using the search or the buttons is not asking for the picture to change under them.
    hd.addEventListener('focusin', (e) => { if (!e.target.closest('[data-hd-ctl]') && timer) { timer.kill(); timer = null; } });
    hd.addEventListener('focusout', () => { if (!userPaused) schedule(); });
    if (pauseBtn && reduce) setPaused(true);
    schedule();
}

// R-80: the hero asks five questions, one at a time. The sentence that says what InfoDot is and the buttons never move. Without this script
// the first question stands alone. Nothing changes by itself when the visitor has asked for reduced motion; the buttons and a swipe still work.
const hq = document.querySelector('[data-hq]');
const hqSlides = hq ? [...hq.querySelectorAll('[data-hq-slide]')] : [];
let hqCurrent = 0;
if (hq && hqSlides.length > 1) {
    const photos = [...hq.querySelectorAll('[data-hq-photo]')];
    const dots = [...hq.querySelectorAll('[data-hq-dot]')];
    const pauseBtn = hq.querySelector('[data-hq-pause]');
    const ctl = hq.querySelector('[data-hq-ctl]');
    const TURN = 7;
    let userPaused = reduce;
    let held = false;
    let clock = null;
    let tl = null;

    const mark = () => {
        hqSlides.forEach((slide, i) => { slide.inert = i !== hqCurrent; });
        dots.forEach((dot, i) => {
            dot.setAttribute('aria-current', i === hqCurrent ? 'true' : 'false');
            dot.style.removeProperty('--hq-fill');
        });
    };

    const show = (index) => {
        const next = (index + hqSlides.length) % hqSlides.length;
        if (next === hqCurrent) return;
        const from = hqCurrent;
        if (tl) tl.progress(1);
        hqCurrent = next;
        mark();
        hqSlides[next].classList.add('is-on');
        photos[next]?.classList.add('is-on');
        const done = () => {
            hqSlides[from].classList.remove('is-on');
            photos[from]?.classList.remove('is-on');
            gsap.set([hqSlides[from], hqSlides[next], ...hqSlides[next].children, photos[from], photos[next], photos[next]?.querySelector('img')].filter(Boolean), { clearProps: 'all' });
        };
        if (reduce) { done(); return; }
        // The old question lifts away, the new one rises into its place, and the photograph is drawn across from the right.
        tl = gsap.timeline({ onComplete: done });
        tl.to(hqSlides[from], { y: -18, autoAlpha: 0, duration: 0.35, ease: 'power2.in' }, 0)
            .fromTo(hqSlides[next].children, { y: 28, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.8, ease: 'expo.out', stagger: 0.08 }, 0.3);
        if (photos[next]) {
            gsap.set(photos[next], { zIndex: 1 });
            tl.fromTo(photos[next], { clipPath: 'inset(0 0 0 100%)' }, { clipPath: 'inset(0 0 0 0%)', duration: 1.1, ease: 'expo.out' }, 0.1)
                .fromTo(photos[next].querySelector('img'), { scale: 1.08 }, { scale: 1, duration: 1.6, ease: 'expo.out' }, 0.1);
        }
    };

    function run() {
        if (clock) { clock.kill(); clock = null; }
        if (userPaused || held || reduce) return;
        const dot = dots[hqCurrent];
        const fill = { v: 0 };
        clock = gsap.to(fill, {
            v: 1, duration: TURN, ease: 'none',
            onUpdate: () => dot?.style.setProperty('--hq-fill', fill.v.toFixed(3)),
            onComplete: () => { show(hqCurrent + 1); run(); },
        });
    }

    const setPaused = (paused) => {
        userPaused = paused;
        if (pauseBtn) {
            pauseBtn.setAttribute('aria-pressed', paused ? 'true' : 'false');
            pauseBtn.setAttribute('aria-label', paused ? 'Play the changing questions' : 'Pause the changing questions');
        }
        if (paused) dots[hqCurrent]?.style.removeProperty('--hq-fill');
        run();
    };

    mark();
    if (ctl) ctl.hidden = false;
    dots.forEach((dot, i) => dot.addEventListener('click', () => { setPaused(true); show(i); }));
    if (pauseBtn) pauseBtn.addEventListener('click', () => setPaused(!userPaused));
    // Someone reading a question with the pointer on it, or using the buttons, is not asking for it to change under them.
    const hold = (on) => { held = on; run(); };
    hq.addEventListener('focusin', (e) => { if (!e.target.closest('[data-hq-ctl]')) hold(true); });
    hq.addEventListener('focusout', () => hold(false));
    hq.querySelector('[data-hq-slides]')?.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') hold(true); });
    hq.querySelector('[data-hq-slides]')?.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') hold(false); });
    // On a touch screen a sideways swipe moves between the questions.
    let startX = null;
    let startY = null;
    hq.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; startY = e.touches[0].clientY; }, { passive: true });
    hq.addEventListener('touchend', (e) => {
        if (startX === null) return;
        const dx = e.changedTouches[0].clientX - startX;
        const dy = e.changedTouches[0].clientY - startY;
        startX = null;
        if (Math.abs(dx) < 48 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
        setPaused(true);
        show(hqCurrent + (dx < 0 ? 1 : -1));
    }, { passive: true });
    if (pauseBtn && reduce) setPaused(true);
    run();
}

// The repositioned homepage (owner, 2026-12-12): "Where is your business today?" shows the processes at the level the visitor picks. Without
// this script every level is shown in turn, so nothing depends on it. It is navigation, not decoration, so it runs with reduced motion too.
const picker = document.querySelector('[data-ho-picker]');
if (picker) {
    const picks = [...picker.querySelectorAll('[data-ho-pick]')];
    const boxes = [...document.querySelectorAll('[data-level]')];
    const choose = (level) => {
        picks.forEach((pick) => pick.setAttribute('aria-pressed', pick.dataset.hoPick === level ? 'true' : 'false'));
        boxes.forEach((box) => { box.hidden = box.dataset.level !== level; });
    };
    picks.forEach((pick) => pick.addEventListener('click', () => choose(pick.dataset.hoPick)));
    picker.hidden = false;
    choose('1');
}

// The next step page: the situation chosen in the hero goes with the visitor to sign-up, so they are not asked it again. The sheets
// themselves change with CSS alone.
const nx = document.querySelector('[data-nx]');
if (nx) {
    const join = nx.querySelector('[data-nx-join]');
    const carry = (stage) => {
        if (!join) return;
        const url = new URL(join.href);
        if (stage) url.searchParams.set('stage', stage);
        else url.searchParams.delete('stage');
        join.href = url.toString();
    };
    nx.addEventListener('change', (e) => {
        if (e.target.name !== 'nx-where') return;
        nx.classList.remove('is-playing'); // the visitor has chosen, so the slides wait
        due = null;
        fetched(e.target); // ahead of the others
        carry(e.target.dataset.stage);
    });
    // The other photographs are fetched one at a time once the page has loaded, the next slide's first.
    // The slides start changing by themselves. A slide the visitor did not choose is not counted as a choice and is not carried to sign-up.
    const slides = [...nx.querySelectorAll('input[name="nx-where"]')];
    const still = nx.querySelector('.nx-still input');
    // Fetches a slide's photograph and says when it can be shown. One that never arrives does not hold the slides for ever.
    const arrived = new Map();
    const fetched = (slide) => {
        if (!arrived.has(slide)) {
            const picture = nx.querySelector(`[data-nx-photo="${slide.value}"]`);
            const img = picture?.querySelector('img');
            arrived.set(slide, new Promise((done) => {
                if (!img) { done(); return; }
                img.addEventListener('error', done, { once: true });
                img.loading = 'eager';
                img.decode().then(done, () => { if (img.complete) done(); else img.addEventListener('load', done, { once: true }); });
            }).then(() => picture?.classList.add('is-in')));
        }
        return arrived.get(slide);
    };
    const begin = () => {
        nx.classList.add('is-ready');
        slides.reduce((before, slide) => before.then(() => fetched(slide)), Promise.resolve());
        if (slides.length > 1 && (slides[0].checked || !slides.some((s) => s.checked))) nx.classList.add('is-playing');
    };
    if (document.readyState === 'complete') begin();
    else window.addEventListener('load', begin);
    // A slide moves on when its time is up and the next photograph is here, and not while somebody is reading or has pressed pause.
    let due = null;
    const move = () => {
        if (!due || !nx.classList.contains('is-playing') || nx.classList.contains('is-held') || still?.checked) return;
        due();
        due = null;
    };
    nx.addEventListener('animationend', (e) => {
        if (e.animationName !== 'nx-fill') return;
        const from = slides.findIndex((s) => s.checked);
        const next = slides[(from + 1) % slides.length];
        fetched(next).then(() => { due = () => { if (slides[from].checked) next.checked = true; }; move(); });
    });
    // Nobody loses what they are reading or about to press: the slides wait while the pointer or the keyboard is on the words.
    const waits = { pointer: false, keyboard: false };
    const wait = (why, on) => { waits[why] = on; nx.classList.toggle('is-held', waits.pointer || waits.keyboard); move(); };
    nx.querySelectorAll('.nx__text, .nx-next').forEach((part) => {
        part.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') wait('pointer', true); });
        part.addEventListener('pointerleave', () => wait('pointer', false));
    });
    nx.addEventListener('focusin', (e) => wait('keyboard', e.target !== still && e.target.matches(':focus-visible')));
    nx.addEventListener('focusout', () => wait('keyboard', false));
    // Pressing play again also restarts slides that stopped because the visitor chose one.
    still?.addEventListener('change', () => { if (!still.checked) { nx.classList.add('is-playing'); move(); } });
    // A browser that restores the page may restore another choice than the first.
    const chosen = nx.querySelector('input[type="radio"]:checked');
    if (chosen && !chosen.defaultChecked) carry(chosen.dataset.stage);
}

// Finding a process by its title, from the titles already on the page. Without the script the field stays hidden and the list is there.
document.querySelectorAll('[data-ho-find]').forEach((finder) => {
    const field = finder.querySelector('[data-ho-find-input]');
    const hits = finder.querySelector('[data-ho-find-hits]');
    const titles = [...document.querySelectorAll('[data-ho-titles]')].flatMap((list) => {
        const area = list.closest('details')?.querySelector('summary span')?.textContent ?? '';
        return [...list.querySelectorAll('li')].map((li) => ({ title: li.textContent.trim(), area }));
    });
    field.addEventListener('input', () => {
        const words = field.value.trim().toLowerCase();
        hits.replaceChildren();
        if (words.length < 2) return;
        const found = titles.filter((t) => t.title.toLowerCase().includes(words) || t.area.toLowerCase().includes(words)).slice(0, finder.closest('.ho-office') ? 4 : 6);
        const rows = found.length ? found : [{ title: 'Nothing by that name yet. Ask it as a question in the library.', area: '' }];
        rows.forEach((row) => {
            const li = document.createElement('li');
            li.textContent = row.title;
            if (row.area) {
                const span = document.createElement('span');
                span.textContent = row.area;
                li.append(span);
            }
            hits.append(li);
        });
    });
    // Enter keeps the visitor here with the matches; only the arrow opens the full library.
    field.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') event.preventDefault();
    });
    finder.hidden = false;
});

// R-80: what the homepage is doing for its visitors, as counts only. A click on a marked button and the first time each part of the story
// comes into view are each sent once, with nothing about the visitor: no cookie, no identifier. The page works the same if nothing arrives.
const trackBase = document.querySelector('[data-hp-track]')?.dataset.hpTrack ?? document.body.dataset.homeTrack;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
if (trackBase && csrf && navigator.sendBeacon) {
    const sent = new Set();
    const send = (event) => {
        if (sent.has(event)) return;
        sent.add(event);
        const body = new FormData();
        body.append('_token', csrf);
        navigator.sendBeacon(`${trackBase}/${event}`, body);
    };
    document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-hp-event]');
        if (!link) return;
        // The hero's main button also says which question was showing when it was pressed.
        send(link.dataset.hpEvent === 'hero_cta' ? `hero_cta_q${hqCurrent + 1}` : link.dataset.hpEvent);
    });
    // Which homepage was shown, and whether "Create account" or "Sign in" was pressed anywhere on it, header included (owner brief, 2026-12-27).
    const shown = document.body.dataset.homeShown;
    if (shown) {
        send(`shown_${shown}`);
        document.addEventListener('click', (e) => {
            const path = e.target.closest('a[href]')?.pathname;
            if (path === '/register') send(`join_${shown}`);
            if (path === '/login') send(`signin_${shown}`);
        });
    }
    document.querySelector('[data-nx]')?.addEventListener('change', (e) => { if (e.target.name === 'nx-where') send(`pick_${e.target.value}`); });
    if ('IntersectionObserver' in window) {
        const seen = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                send(`reach_${entry.target.dataset.hpReach}`);
                seen.unobserve(entry.target);
            });
        }, { rootMargin: '-25% 0px -25% 0px' });
        document.querySelectorAll('[data-hp-reach]').forEach((el) => seen.observe(el));
    }
}

// R-73: the journey's stages become tabs (WAI-ARIA tabs: arrows, Home and End move between them, only the chosen tab is in the Tab
// order). Without this script every stage is simply shown in turn, so nothing depends on it. It runs with or without motion: it is
// navigation, not decoration.
const tablist = document.querySelector('[data-journey-tabs]');
if (tablist) {
    const tabs = [...tablist.querySelectorAll('[data-journey-tab]')];
    const panels = tabs.map((tab) => document.getElementById(tab.getAttribute('aria-controls')));
    const select = (index, focus) => {
        tabs.forEach((tab, i) => {
            const on = i === index;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            if (panels[i]) {
                panels[i].hidden = !on;
                panels[i].setAttribute('aria-labelledby', tab.id);
                panels[i].tabIndex = 0;
            }
        });
        if (focus) tabs[index].focus();
        // R-74: five tabs scroll sideways on a phone; keep the chosen one in view (never on the first paint).
        if (focus !== null && tablist.scrollWidth > tablist.clientWidth) {
            const tab = tabs[index];
            tablist.scrollTo({ left: tab.offsetLeft - (tablist.clientWidth - tab.offsetWidth) / 2, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    };
    tablist.hidden = false;
    document.querySelector('.hp-journey')?.classList.add('is-tabbed');
    select(0, null);
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => select(index, false));
        tab.addEventListener('keydown', (event) => {
            const last = tabs.length - 1;
            const next = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            select(next, true);
        });
    });
}

// The layout's own timer shows the page if this file is late. If it has already fired, the visitor is looking at the finished
// page: hiding it again to animate it in would be a flicker, so the motion is skipped altogether.
const shownAlready = root.classList.contains('motion-failsafe');

if (root.classList.contains('has-motion') && !reduce && !shownAlready) {
    window.clearTimeout(window.__motionFailsafe);

    // If anything below fails to run, show the page rather than leave it blank.
    const failsafe = window.setTimeout(() => root.classList.add('motion-failsafe'), 1500);

    // Starting is not enough to stand the failsafe down: a throttled tab starts the timeline and then barely advances it.
    // It is cleared only once the title has actually arrived.
    const hero = gsap.timeline({ defaults: { ease: 'expo.out' } });
    hero.call(() => window.clearTimeout(failsafe), [], 1.1);
    // Each homepage version has its own hero; the failsafe is cleared at the same moment whichever one arrives.
    // The earlier homepages (search first, all in one place, the story page) share the photograph hero; each part arrives only if that page has it.
    if (document.querySelector('.lp-hero')) {
        const parts = [
            ['.lp-hero__bg', { scale: 1.08 }, { scale: 1, duration: 2.4, ease: 'power2.out' }, 0],
            ['[data-hx-ledger]', { y: 34, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 1 }, 0.7],
            // The library card arrives as one piece. Its rows used to slide in one after another, and the last one was still
            // faint when a slow machine read the page (the accessibility scan flagged it as low contrast on 26 December).
            ['.lp-hero__title', { y: 28, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 1 }, 0.1],
            ['.lp-hero__sub', { y: 20, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.9 }, 0.3],
            ['.lp-hero__what', { y: 16, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.9 }, 0.38],
            ['.lp-hero .dsr--page', { y: 24, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 1 }, 0.45],
            ['.lp-chips', { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.3 }, 0.75],
            ['.lp-chips li', { y: 14, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.7, stagger: 0.07 }, 0.75],
            ['.hp-hero__actions', { y: 16, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.8 }, 0.75],
            ['.lp-hero__ask', { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.6 }, 1.2],
        ];
        parts.filter(([target]) => document.querySelector(target)).forEach(([target, from, to, at]) => hero.fromTo(target, from, to, at));
    } else {
        hero
            .fromTo('.hq__slide.is-on > *, .hq--member .hq__q, .hq--member .hq__line', { y: 32, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 1, stagger: 0.1 }, 0.1)
            .fromTo('.hq__what', { y: 16, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.9 }, 0.4)
            .fromTo('.hq__actions', { y: 16, autoAlpha: 0 }, { y: 0, autoAlpha: 1, duration: 0.8 }, 0.5)
            .fromTo('.hq__photo.is-on', { clipPath: 'inset(0 0 0 100%)' }, { clipPath: 'inset(0 0 0 0%)', duration: 1.3, clearProps: 'clipPath' }, 0.15);
    }

    // Leaving the hero: the photograph drifts down slower than the page, the words lift away a little faster.
    const heroEnd = { trigger: document.querySelector('.lp-hero') ? '.lp-hero' : '.hq', start: 'top top', end: 'bottom top', scrub: true };
    gsap.to('[data-hero-inner]', { y: -56, ease: 'none', scrollTrigger: heroEnd });

    // Below the hero: whatever comes into view rises into place, grouped so a section's parts arrive one after another.
    // Content starts arriving the moment its top edge is on screen and is fully there within about half a second, so a normal scroll
    // never lands on blank space. A group that arrives together shares at most 0.3s of stagger, however many parts it has.
    // R-68: only what is still below the screen is hidden, each part arrives once and stays (motion.js).
    arriveEach(ScrollTrigger, '[data-reveal]');

    // Photographs drift a little against the scroll, so the page has depth without anything looping.
    gsap.utils.toArray('[data-parallax]').forEach((frame) => {
        const img = frame.querySelector('img');
        if (!img) return;
        gsap.fromTo(img, { yPercent: -5 }, {
            yPercent: 5, ease: 'none',
            scrollTrigger: { trigger: frame, start: 'top bottom', end: 'bottom top', scrub: true },
        });
    });

    // Lines that fill as their steps are passed: how it works, and who InfoDot is for. Each step lights once the line has reached it.
    gsap.utils.toArray('[data-journey]').forEach((list) => {
        const stages = gsap.utils.toArray('[data-stage]', list);
        if (!stages.length) return;
        list.style.setProperty('--lp-progress', '0.02');
        stages[0].classList.add('is-passed');
        ScrollTrigger.create({
            trigger: list, start: 'top 80%', end: 'bottom 55%', scrub: 0.4,
            onUpdate: (self) => {
                list.style.setProperty('--lp-progress', String(Math.max(0.02, self.progress)));
                stages.forEach((stage, index) => stage.classList.toggle('is-passed', index === 0 || self.progress >= index / Math.max(1, stages.length - 1) * 0.92));
            },
        });
    });

    // A question becomes knowledge: the line runs through four stations, and the stamp lands on the third.
    const chain = document.querySelector('[data-chain]');
    if (chain) {
        const stations = gsap.utils.toArray('[data-station]', chain);
        const stamp = chain.querySelector('[data-stamp]');
        chain.style.setProperty('--lp-progress', '0.02');
        stations[0]?.classList.add('is-lit');
        ScrollTrigger.create({
            trigger: chain, start: 'top 78%', end: 'bottom 50%', scrub: 0.4,
            onUpdate: (self) => {
                chain.style.setProperty('--lp-progress', String(Math.max(0.02, self.progress)));
                stations.forEach((station, index) => station.classList.toggle('is-lit', index === 0 || self.progress >= index / Math.max(1, stations.length - 1) * 0.9));
                if (stamp && self.progress >= 2 / Math.max(1, stations.length - 1) * 0.9) stamp.classList.add('is-stamped');
            },
        });
    }

    // The closing line is written across the page once, and the photographs breathe in as they pass.
    const ctaTitle = document.querySelector('[data-cta-title]');
    if (ctaTitle) {
        arrive(ScrollTrigger, document.querySelector('.hp-cta'), ctaTitle, { clipPath: 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0% 0 0)', duration: 0.7, ease: 'expo.out', clearProps: 'clipPath' });
    }
    gsap.utils.toArray('.lp-photo__frame img, .lp-band__frame img').forEach((img) => {
        gsap.fromTo(img, { scale: 1.1 }, {
            scale: 1, ease: 'none',
            scrollTrigger: { trigger: img.parentElement, start: 'top bottom', end: 'center center', scrub: true },
        });
    });

    window.addEventListener('load', () => ScrollTrigger.refresh());
}

// On a phone the join button stays within reach once the hero has scrolled away, and steps aside at the close.
const bar = document.querySelector('[data-hs-bar]');
if (bar && hq && 'IntersectionObserver' in window) {
    const state = { hero: true, close: false };
    const update = () => { bar.hidden = state.hero || state.close; };
    // The hero counts as gone once only its last sliver is left under the top bar.
    new IntersectionObserver(([entry]) => { state.hero = entry.isIntersecting; update(); }, { rootMargin: '-35% 0px 0px 0px' }).observe(hq);
    const close = document.querySelector('.hs-close');
    if (close) new IntersectionObserver(([entry]) => { state.close = entry.isIntersecting; update(); }).observe(close);
}
