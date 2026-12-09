import Alpine from 'alpinejs';
import { initHustleMotion } from './motionEngine';

window.Alpine = Alpine;

initHustleMotion();

/**
 * Shared-element spring indicator directive (Framer Motion layoutId equivalent).
 * Usage: container gets `x-pill="activeTab"` + `<div data-layout-pill ...>`,
 * items get `data-pill-value="tabName"`.
 */
Alpine.directive('pill', (el, { expression }, { effect, evaluateLater, cleanup }) => {
    const evaluate = evaluateLater(expression);
    const pill = el.querySelector('[data-layout-pill]');
    if (!pill) {
        return;
    }

    let currentVal = null;
    let hasMounted = false;

    const sync = (immediate = false) => {
        if (currentVal === null || currentVal === undefined) {
            return;
        }
        const buttons = Array.from(el.querySelectorAll('[data-pill-value]'));
        const activeBtn = buttons.find((btn) => btn.dataset.pillValue === String(currentVal));
        if (activeBtn && window.HustleMotion) {
            window.HustleMotion.glidePill(el, activeBtn, pill, immediate);
        }
    };

    effect(() => {
        evaluate((val) => {
            const prevVal = currentVal;
            currentVal = val;
            requestAnimationFrame(() => {
                sync(!hasMounted || prevVal === val);
                hasMounted = true;
            });
        });
    });

    const resizeObserver = new ResizeObserver(() => {
        sync(true);
    });
    resizeObserver.observe(el);

    cleanup(() => {
        resizeObserver.disconnect();
    });
});

Alpine.start();

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker
            .register('/sw.js?v=3', { updateViaCache: 'none' })
            .then((registration) => registration.update().catch(() => {}))
            .catch(() => {});
    });
}
