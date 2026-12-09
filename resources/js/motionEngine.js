/**
 * HustleOS Motion Engine
 * Spring physics (Framer Motion-style), inertia smooth scrolling (Lenis-style),
 * scroll-scrubbed timelines, shared-element FLIP pills, and cursor spotlight/tilt.
 */

const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)';

function prefersReducedMotion() {
    return window.matchMedia?.(REDUCED_MOTION_QUERY)?.matches ?? false;
}

/**
 * Solve a damped harmonic oscillator curve into normalized progress keyframes.
 */
function solveSpringFrames({ stiffness = 280, damping = 24, mass = 1, steps = 28 } = {}) {
    const dt = 1 / 60;
    const maxFrames = 140;
    let position = 0;
    let velocity = 0;
    const raw = [0];

    for (let i = 0; i < maxFrames; i += 1) {
        const springForce = -stiffness * (position - 1);
        const dampingForce = -damping * velocity;
        const acceleration = (springForce + dampingForce) / mass;

        velocity += acceleration * dt;
        position += velocity * dt;
        raw.push(position);

        if (i > 12 && Math.abs(1 - position) < 0.002 && Math.abs(velocity) < 0.002) {
            break;
        }
    }

    raw[raw.length - 1] = 1;
    const durationMs = Math.max(260, Math.min(950, Math.round(raw.length * (1000 / 60))));

    const sampled = [];
    for (let s = 0; s <= steps; s += 1) {
        const index = Math.min(raw.length - 1, Math.round((s / steps) * (raw.length - 1)));
        sampled.push(raw[index]);
    }

    return { values: sampled, durationMs };
}

/**
 * Run a spring-driven Web Animation on a DOM element.
 */
export function springAnimate(
    el,
    {
        fromY = 18,
        toY = 0,
        fromX = 0,
        toX = 0,
        fromScale = 0.96,
        toScale = 1,
        fromOpacity = 0,
        toOpacity = 1,
        fromBlur = 4,
        toBlur = 0,
        delay = 0,
        stiffness = 280,
        damping = 24,
        mass = 1,
    } = {}
) {
    if (!el || typeof el.animate !== 'function' || prefersReducedMotion()) {
        if (el) {
            el.style.opacity = String(toOpacity);
            el.style.transform = '';
            el.style.filter = '';
        }
        return null;
    }

    const { values, durationMs } = solveSpringFrames({ stiffness, damping, mass });
    const keyframes = values.map((p, idx) => {
        const x = fromX + (toX - fromX) * p;
        const y = fromY + (toY - fromY) * p;
        const scale = fromScale + (toScale - fromScale) * p;
        const opacityProgress = Math.min(1, Math.max(0, (idx / (values.length - 1)) * 1.45));
        const opacity = fromOpacity + (toOpacity - fromOpacity) * opacityProgress;
        const blur = Math.max(0, fromBlur + (toBlur - fromBlur) * Math.min(1, p * 1.15));

        return {
            transform: `translate3d(${x.toFixed(2)}px, ${y.toFixed(2)}px, 0) scale(${scale.toFixed(4)})`,
            opacity: Number(opacity.toFixed(3)),
            filter: blur > 0.05 ? `blur(${blur.toFixed(2)}px)` : 'none',
        };
    });

    if (el._hustleSpringAnim) {
        try {
            el._hustleSpringAnim.cancel();
        } catch (_) {}
    }

    const anim = el.animate(keyframes, {
        duration: durationMs,
        delay,
        easing: 'linear',
        fill: 'both',
    });

    anim.onfinish = () => {
        el.style.opacity = '';
        el.style.transform = '';
        el.style.filter = '';
        anim.cancel();
    };

    el._hustleSpringAnim = anim;
    return anim;
}

/**
 * Shared-element FLIP spring pill glide (Framer Motion layoutId equivalent).
 */
export function glidePill(container, activeEl, pillEl, immediate = false) {
    if (!container || !activeEl || !pillEl) {
        return;
    }

    const cRect = container.getBoundingClientRect();
    const aRect = activeEl.getBoundingClientRect();

    if (cRect.width === 0 || aRect.width === 0) {
        return;
    }

    const targetLeft = activeEl.offsetLeft;
    const targetTop = activeEl.offsetTop;
    const targetW = activeEl.offsetWidth;
    const targetH = activeEl.offsetHeight;

    const prev = pillEl._pillRect;
    pillEl.style.opacity = '1';

    if (immediate || !prev || prefersReducedMotion() || typeof pillEl.animate !== 'function') {
        pillEl.style.width = `${targetW}px`;
        pillEl.style.height = `${targetH}px`;
        pillEl.style.transform = `translate3d(${targetLeft}px, ${targetTop}px, 0)`;
        pillEl._pillRect = { left: targetLeft, top: targetTop, width: targetW, height: targetH };
        return;
    }

    const { values, durationMs } = solveSpringFrames({ stiffness: 390, damping: 30, mass: 0.9, steps: 22 });
    const frames = values.map((p) => {
        const left = prev.left + (targetLeft - prev.left) * p;
        const top = prev.top + (targetTop - prev.top) * p;
        const width = Math.max(8, prev.width + (targetW - prev.width) * p);
        const height = Math.max(8, prev.height + (targetH - prev.height) * p);
        return {
            transform: `translate3d(${left.toFixed(2)}px, ${top.toFixed(2)}px, 0)`,
            width: `${width.toFixed(2)}px`,
            height: `${height.toFixed(2)}px`,
        };
    });

    if (pillEl._pillAnim) {
        try {
            pillEl._pillAnim.cancel();
        } catch (_) {}
    }

    const anim = pillEl.animate(frames, { duration: Math.min(460, durationMs), easing: 'linear', fill: 'both' });
    anim.onfinish = () => {
        pillEl.style.width = `${targetW}px`;
        pillEl.style.height = `${targetH}px`;
        pillEl.style.transform = `translate3d(${targetLeft}px, ${targetTop}px, 0)`;
        anim.cancel();
    };

    pillEl._pillAnim = anim;
    pillEl._pillRect = { left: targetLeft, top: targetTop, width: targetW, height: targetH };
}

/**
 * Spring number ticker for KPI stats.
 */
export function animateNumberCounter(el) {
    if (!el || el.dataset.counted === 'true') {
        return;
    }

    const target = Number(el.dataset.countTo);
    if (!Number.isFinite(target)) {
        return;
    }

    el.dataset.counted = 'true';
    const prefix = el.dataset.countPrefix || '';
    const suffix = el.dataset.countSuffix || '';
    const useLocale = el.dataset.countLocale !== 'false';

    if (prefersReducedMotion()) {
        const formatted = useLocale ? Math.abs(target).toLocaleString('id-ID') : String(Math.abs(target));
        el.textContent = `${target < 0 ? '-' : ''}${prefix}${formatted}${suffix}`;
        return;
    }

    const duration = 760;
    const start = performance.now();
    const startValue = 0;

    const frame = (now) => {
        const t = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - t, 3.6);
        const current = Math.round(startValue + (target - startValue) * eased);
        const sign = current < 0 ? '-' : '';
        const absVal = Math.abs(current);
        const formatted = useLocale ? absVal.toLocaleString('id-ID') : String(absVal);
        el.textContent = `${sign}${prefix}${formatted}${suffix}`;

        if (t < 1) {
            requestAnimationFrame(frame);
        } else {
            const finalSign = target < 0 ? '-' : '';
            const finalFormatted = useLocale ? Math.abs(target).toLocaleString('id-ID') : String(Math.abs(target));
            el.textContent = `${finalSign}${prefix}${finalFormatted}${suffix}`;
        }
    };

    requestAnimationFrame(frame);
}

/**
 * Check if an element resides inside a scrollable child container that can consume wheel delta.
 */
function findInnerScrollable(target, deltaY) {
    let node = target instanceof Element ? target : null;
    while (node && node !== document.body && node !== document.documentElement) {
        const tag = node.tagName;
        if (tag === 'SELECT' || tag === 'TEXTAREA' || tag === 'INPUT') {
            return node;
        }

        const style = window.getComputedStyle(node);
        const overflowY = style.overflowY;
        const isScrollable = (overflowY === 'auto' || overflowY === 'scroll') && node.scrollHeight > node.clientHeight + 2;

        if (isScrollable) {
            const atTop = node.scrollTop <= 0;
            const atBottom = node.scrollTop + node.clientHeight >= node.scrollHeight - 1;
            if ((deltaY < 0 && !atTop) || (deltaY > 0 && !atBottom)) {
                return node;
            }
        }
        node = node.parentElement;
    }
    return null;
}

/**
 * Initialize inertia smooth scrolling (desktop mouse wheel + anchor/programmatic scroll).
 */
function createSmoothScroller(onTick) {
    let currentY = window.scrollY;
    let targetY = window.scrollY;
    let rafId = null;
    let lastTime = 0;
    let animatingProgrammatic = false;
    let progStartY = 0;
    let progTargetY = 0;
    let progStartTime = 0;
    let progDuration = 720;

    const getMaxScroll = () => Math.max(0, document.documentElement.scrollHeight - window.innerHeight);

    const clamp = (val) => Math.max(0, Math.min(getMaxScroll(), val));

    const easeOutExpo = (t) => (t === 1 ? 1 : 1 - Math.pow(2, -10 * t));

    const step = (now) => {
        if (!lastTime) {
            lastTime = now;
        }
        const dt = Math.min(0.05, Math.max(0.001, (now - lastTime) / 1000));
        lastTime = now;

        if (animatingProgrammatic) {
            const elapsed = now - progStartTime;
            const t = Math.min(1, elapsed / progDuration);
            currentY = progStartY + (progTargetY - progStartY) * easeOutExpo(t);
            targetY = currentY;
            window.scrollTo({ top: currentY, behavior: 'auto' });
            onTick?.();

            if (t < 1) {
                rafId = requestAnimationFrame(step);
            } else {
                currentY = progTargetY;
                targetY = progTargetY;
                animatingProgrammatic = false;
                rafId = null;
                lastTime = 0;
                onTick?.();
            }
            return;
        }

        const diff = targetY - currentY;
        if (Math.abs(diff) < 0.45) {
            currentY = targetY;
            window.scrollTo({ top: currentY, behavior: 'auto' });
            onTick?.();
            rafId = null;
            lastTime = 0;
            return;
        }

        const lerpFactor = 1 - Math.exp(-10.5 * dt);
        currentY += diff * lerpFactor;
        window.scrollTo({ top: currentY, behavior: 'auto' });
        onTick?.();
        rafId = requestAnimationFrame(step);
    };

    const ensureLoop = () => {
        if (!rafId) {
            lastTime = 0;
            rafId = requestAnimationFrame(step);
        }
    };

    const isCoarsePointer = window.matchMedia?.('(pointer: coarse)')?.matches ?? false;

    if (!isCoarsePointer && !prefersReducedMotion()) {
        window.addEventListener(
            'wheel',
            (e) => {
                if (e.ctrlKey || e.metaKey || e.defaultPrevented) {
                    return;
                }
                if (document.documentElement.dataset.modalLock === 'true') {
                    return;
                }
                if (findInnerScrollable(e.target, e.deltaY)) {
                    return;
                }

                const maxScroll = getMaxScroll();
                if (maxScroll <= 0) {
                    return;
                }

                e.preventDefault();
                animatingProgrammatic = false;

                if (Math.abs(window.scrollY - currentY) > 12) {
                    currentY = window.scrollY;
                    targetY = window.scrollY;
                }

                const multiplier = e.deltaMode === 1 ? 34 : e.deltaMode === 2 ? window.innerHeight * 0.85 : 1;
                targetY = clamp(targetY + e.deltaY * multiplier);
                ensureLoop();
            },
            { passive: false }
        );
    }

    window.addEventListener(
        'scroll',
        () => {
            if (!rafId && !animatingProgrammatic) {
                currentY = window.scrollY;
                targetY = window.scrollY;
            }
            onTick?.();
        },
        { passive: true }
    );

    return {
        scrollTo(target, { offset = -80, duration = 700 } = {}) {
            let destY = 0;
            if (typeof target === 'number') {
                destY = target;
            } else if (typeof target === 'string') {
                const el = document.querySelector(target);
                if (!el) return;
                destY = el.getBoundingClientRect().top + window.scrollY + offset;
            } else if (target instanceof Element) {
                destY = target.getBoundingClientRect().top + window.scrollY + offset;
            }

            destY = clamp(destY);

            if (prefersReducedMotion()) {
                window.scrollTo({ top: destY, behavior: 'auto' });
                return;
            }

            progStartY = window.scrollY;
            progTargetY = destY;
            progStartTime = performance.now();
            progDuration = duration;
            animatingProgrammatic = true;
            ensureLoop();
        },
    };
}

/**
 * Initialize viewport scroll-reveal observer and scroll-scrubbed timelines.
 */
export function initHustleMotion() {
    if (window.__hustleMotionInitialized) {
        return window.HustleMotion;
    }
    window.__hustleMotionInitialized = true;

    const root = document.documentElement;
    root.classList.add('motion-ready');

    const updateScrollTelemetry = () => {
        const scrollY = window.scrollY;
        const maxScroll = Math.max(1, root.scrollHeight - window.innerHeight);
        const progress = Math.min(1, Math.max(0, scrollY / maxScroll));

        root.style.setProperty('--scroll-y', `${scrollY.toFixed(1)}px`);
        root.style.setProperty('--scroll-progress', progress.toFixed(4));

        const header = document.getElementById('workspace-header');
        if (header) {
            header.classList.toggle('is-scrolled', scrollY > 18);
        }

        const backToTop = document.getElementById('scroll-top-pill');
        if (backToTop) {
            backToTop.classList.toggle('is-visible', scrollY > 280);
        }

        // Ambient parallax orbs
        document.querySelectorAll('[data-parallax-speed]').forEach((el) => {
            const speed = Number(el.dataset.parallaxSpeed || 0);
            const y = scrollY * speed;
            el.style.setProperty('--parallax-y', `${y.toFixed(1)}px`);
        });

        // Timeline scroll scrubbing for #hustle-timeline
        const timeline = document.getElementById('hustle-timeline');
        if (timeline && timeline.offsetParent !== null) {
            const rect = timeline.getBoundingClientRect();
            const vh = window.innerHeight;
            const totalTravel = Math.max(1, rect.height - vh * 0.45);
            const traveled = vh * 0.42 - rect.top;
            const tlProgress = Math.min(1, Math.max(0, traveled / totalTravel));

            timeline.style.setProperty('--timeline-progress', tlProgress.toFixed(4));

            // Detect active milestone closest to upper-middle reading focal point
            const focusY = vh * 0.38;
            let closestPhase = 0;
            let closestDist = Infinity;

            const nodes = timeline.querySelectorAll('[data-timeline-phase]');
            nodes.forEach((node) => {
                const nRect = node.getBoundingClientRect();
                const center = nRect.top + nRect.height * 0.35;
                const dist = Math.abs(center - focusY);
                if (dist < closestDist) {
                    closestDist = dist;
                    closestPhase = Number(node.dataset.timelinePhase || 0);
                }
            });

            window.dispatchEvent(
                new CustomEvent('hustle:timeline-progress', {
                    detail: { progress: tlProgress, activePhase: closestPhase },
                })
            );
        }
    };

    const scroller = createSmoothScroller(updateScrollTelemetry);

    // Viewport IntersectionObserver for staggered Framer spring entrances
    const revealElement = (el) => {
        if (!el || el.dataset.revealed === 'true') {
            return;
        }
        if (el.offsetParent === null) {
            return;
        }
        el.dataset.revealed = 'true';
        el.classList.add('is-revealed');

        const delay = Number(el.dataset.delay || 0);
        const yOffset = Number(el.dataset.revealY ?? 22);
        const scale = Number(el.dataset.revealScale ?? 0.965);
        const blur = Number(el.dataset.revealBlur ?? 4);

        springAnimate(el, {
            fromY: yOffset,
            toY: 0,
            fromScale: scale,
            toScale: 1,
            fromOpacity: 0,
            toOpacity: 1,
            fromBlur: blur,
            toBlur: 0,
            delay,
            stiffness: 290,
            damping: 25,
        });

        el.querySelectorAll?.('[data-count-to]').forEach((counter) => animateNumberCounter(counter));
    };

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    revealElement(entry.target);
                    observer.unobserve(entry.target);
                }
            });
        },
        {
            threshold: 0.08,
            rootMargin: '0px 0px -36px 0px',
        }
    );

    const observeAllReveals = () => {
        document.querySelectorAll('[data-motion-reveal]').forEach((el) => {
            if (el.dataset.revealed !== 'true') {
                observer.observe(el);
            }
        });
    };

    // Counter observer for standalone counters outside data-motion-reveal
    const counterObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    animateNumberCounter(entry.target);
                    counterObserver.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.25 }
    );

    document.querySelectorAll('[data-count-to]').forEach((el) => {
        counterObserver.observe(el);
    });

    // Global mouse cursor spotlight & 3D magnetic tilt via pointer delegation
    if (!prefersReducedMotion()) {
        document.addEventListener(
            'pointermove',
            (e) => {
                const card = e.target instanceof Element ? e.target.closest('.framer-card') : null;
                if (!card) return;
                const rect = card.getBoundingClientRect();
                const x = e.clientX - rect.left;
                const y = e.clientY - rect.top;
                card.style.setProperty('--mx', `${x.toFixed(1)}px`);
                card.style.setProperty('--my', `${y.toFixed(1)}px`);

                if (card.hasAttribute('data-framer-tilt')) {
                    const nx = (x / Math.max(1, rect.width) - 0.5) * 2;
                    const ny = (y / Math.max(1, rect.height) - 0.5) * 2;
                    const maxTilt = Number(card.dataset.tiltMax || 2.4);
                    card.style.setProperty('--rx', `${(-ny * maxTilt).toFixed(2)}deg`);
                    card.style.setProperty('--ry', `${(nx * maxTilt).toFixed(2)}deg`);
                }
            },
            { passive: true }
        );

        document.addEventListener(
            'pointerout',
            (e) => {
                const card = e.target instanceof Element ? e.target.closest('[data-framer-tilt]') : null;
                if (!card) return;
                if (e.relatedTarget instanceof Node && card.contains(e.relatedTarget)) {
                    return;
                }
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
            },
            { passive: true }
        );
    }

    const replayVisibleSection = (sectionEl) => {
        if (!sectionEl) return;
        const targets = sectionEl.querySelectorAll('[data-motion-reveal]');
        targets.forEach((el, idx) => {
            el.dataset.revealed = 'false';
            el.classList.remove('is-revealed');
            if (!el.dataset.delay) {
                el.dataset.delay = String(Math.min(260, idx * 45));
            }
            const rect = el.getBoundingClientRect();
            if (rect.top < window.innerHeight * 0.95) {
                revealElement(el);
            } else {
                observer.observe(el);
            }
        });
        updateScrollTelemetry();
    };

    observeAllReveals();
    updateScrollTelemetry();

    // Sync initial telemetry after layout settles
    requestAnimationFrame(() => {
        updateScrollTelemetry();
    });

    window.HustleMotion = {
        scrollTo: scroller.scrollTo,
        springAnimate,
        glidePill,
        replayVisibleSection,
        refreshTelemetry: updateScrollTelemetry,
        observeReveals: observeAllReveals,
    };

    return window.HustleMotion;
}
