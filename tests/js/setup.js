import { afterEach, vi } from 'vitest';
import { enableAutoUnmount } from '@vue/test-utils';

// jsdom has no scrolling; the router's scrollBehavior calls this (node-environment files have no window).
if (typeof window !== 'undefined') window.scrollTo = vi.fn();

// every mounted wrapper is unmounted after its test, so nothing keeps running between tests
enableAutoUnmount(afterEach);

afterEach(() => {
    vi.useRealTimers();
});
