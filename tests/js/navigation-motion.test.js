import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { START_LOCATION } from 'vue-router';
import { createNavigationMotion } from '@/router/navigationMotion';
import { trackRead, trackRequest } from '@/api/pendingAction';

describe('page navigation feedback', () => {
    const home = { path: '/' };
    const jobs = { path: '/jobs' };
    const about = { path: '/about' };
    let motion;
    let main;

    beforeEach(() => {
        vi.useFakeTimers();
        motion = createNavigationMotion();
        main = document.createElement('main');
        main.id = 'main';
        document.body.append(main);
    });

    afterEach(() => {
        motion.clear();
        main.remove();
        vi.useRealTimers();
    });

    it('does not fade on mount, filter changes or a redirect back to the original page', async () => {
        motion.start(jobs, START_LOCATION);
        expect(motion.state.value).toBeUndefined();
        motion.start(about, jobs);
        await motion.leave(about);
        const returned = { ...jobs, query: { q: 'doctor' }, redirectedFrom: about };
        motion.start(returned, jobs);
        await motion.finish(returned);
        expect(motion.state.value).toBeUndefined();
        expect(main.dataset.pageLeaving).toBeUndefined();
        expect(main.dataset.pageArrival).toBeUndefined();
    });

    it('waits for the outgoing animation, then fades in cached pages and removes the bar', async () => {
        const exit = Promise.withResolvers();
        main.getAnimations = () => [{ animationName: 'ui-page-leave', finished: exit.promise }];
        motion.start(jobs, home);
        const ready = motion.leave(jobs);
        expect(motion.state.value).toBe('loading');
        expect(main.dataset.pageLeaving).toBe('');
        exit.resolve();
        await ready;
        await motion.finish(jobs);
        expect(main.dataset.pageLeaving).toBeUndefined();
        expect(main.dataset.pageArrival).toBe('a');
        expect(motion.state.value).toBe('complete');
        vi.runAllTimers();
        expect(motion.state.value).toBeUndefined();
    });

    it('waits for all initial reads, including failures, without waiting for unrelated work', async () => {
        const slow = Promise.withResolvers();
        const failed = Promise.withResolvers();
        motion.start(jobs, home);
        trackRead(new Promise(() => {}));
        await motion.leave(jobs);
        trackRequest(new Promise(() => {}));
        trackRead(slow.promise);
        trackRead(failed.promise);
        const done = motion.finish(jobs);
        await Promise.resolve();
        trackRead(new Promise(() => {}));
        failed.reject(new Error('unavailable'));
        await vi.runAllTimersAsync();
        expect(motion.state.value).toBe('loading');
        slow.resolve();
        await done;
        expect(motion.state.value).toBe('complete');
    });

    it('ignores stale requests, errors and completion timers during rapid navigation', async () => {
        motion.start(jobs, home);
        await motion.leave(jobs);
        const slow = Promise.withResolvers();
        trackRead(slow.promise);
        const done = motion.finish(jobs);
        await Promise.resolve();
        motion.start(about, jobs);
        motion.cancel(jobs);
        slow.resolve();
        await done;
        expect(motion.state.value).toBe('loading');
        await motion.leave(about);
        await motion.finish(about);
        expect(main.dataset.pageArrival).toBe('b');
        motion.start(home, about);
        vi.runAllTimers();
        expect(motion.state.value).toBe('loading');
    });

    it('clears the dimmed view on error, duplicate redirects and page hide', async () => {
        for (const stop of [() => motion.cancel(jobs), () => motion.cancel({ ...home, redirectedFrom: jobs }), motion.clear]) {
            motion.start(jobs, home);
            await motion.leave(jobs);
            stop();
            await motion.finish(jobs);
            expect(motion.state.value).toBeUndefined();
            expect(main.dataset.pageLeaving).toBeUndefined();
            expect(main.dataset.pageArrival).toBeUndefined();
        }
    });
});
