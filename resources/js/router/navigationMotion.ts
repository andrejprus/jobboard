import { nextTick, shallowRef } from 'vue';
import { START_LOCATION, type RouteLocationNormalized } from 'vue-router';
import { collectPageReads } from '@/api/pendingAction';

type Visit = {
    to: RouteLocationNormalized;
    leaving?: HTMLElement;
    takeReads?: ReturnType<typeof collectPageReads>;
};

export function createNavigationMotion() {
    const state = shallowRef<'loading' | 'complete'>();
    let visit: Visit | undefined;
    let hide: ReturnType<typeof setTimeout> | undefined;

    function clear() {
        clearTimeout(hide);
        visit?.takeReads?.();
        visit?.leaving?.removeAttribute('data-page-leaving');
        visit = undefined;
        state.value = undefined;
    }

    function start(to: RouteLocationNormalized, from: RouteLocationNormalized) {
        clear();
        if (from === START_LOCATION || to.path === from.path) return;
        visit = { to };
        state.value = 'loading';
    }

    // Only dim the old content when guards, translations and route chunks are ready.
    async function leave(to: RouteLocationNormalized) {
        const current = visit;
        if (!current || current.to !== to) return;
        const main = document.getElementById('main');
        if (main && !document.hidden && !document.activeViewTransition) {
            current.leaving = main;
            main.dataset.pageLeaving = '';
            const exit = main.getAnimations?.().find(animation =>
                'animationName' in animation && animation.animationName === 'ui-page-leave');
            // Removing the attribute on a superseding navigation cancels the animation.
            if (exit) {
                const endOnHide = () => { if (document.hidden) exit.cancel(); };
                document.addEventListener('visibilitychange', endOnHide);
                await exit.finished.catch(() => undefined);
                document.removeEventListener('visibilitychange', endOnHide);
            }
        }
        if (visit === current) current.takeReads = collectPageReads();
    }

    function cancel(to: RouteLocationNormalized) {
        if (visit && (visit.to === to || to.redirectedFrom === visit.to)) clear();
    }

    async function finish(to: RouteLocationNormalized) {
        const current = visit;
        if (!current || current.to !== to) return;
        await nextTick();
        if (visit !== current) return;
        current.leaving?.removeAttribute('data-page-leaving');
        const main = document.getElementById('main');
        if (main && !document.hidden && !document.activeViewTransition) {
            main.dataset.pageArrival = main.dataset.pageArrival === 'a' ? 'b' : 'a';
        }
        const reads = current.takeReads?.();
        if (reads?.size) await Promise.allSettled(reads);
        if (visit !== current) return;
        state.value = 'complete';
        // Let the bar reach the edge and dissolve without delaying route resolution.
        hide = setTimeout(clear, 400);
    }

    return { state, start, leave, finish, cancel, clear };
}

export const navigationMotion = createNavigationMotion();
