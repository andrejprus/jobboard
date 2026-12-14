import { afterEach, vi } from 'vitest';
import { enableAutoUnmount } from '@vue/test-utils';
import { seedInterfaceMessages } from '../../resources/js/localization/messages';
import english from '../../resources/js/localization/locales/en.json';

// UiForm imports its rule catalog on first use. Keeping it in the module cache lets a submit settle
// within flushPromises instead of racing the first transform of the file.
await import('../../resources/js/generated/validationRules');

seedInterfaceMessages(english);
if (typeof document !== 'undefined') {
    const identity = document.createElement('meta');
    identity.name = 'application-name';
    identity.content = 'Portal Fixture';
    document.head.append(identity);
}

// jsdom has no scrolling; the router's scrollBehavior calls this (node-environment files have no window).
if (typeof window !== 'undefined') window.scrollTo = vi.fn();
if (typeof HTMLElement !== 'undefined' && !HTMLElement.prototype.scrollIntoView) {
    HTMLElement.prototype.scrollIntoView = vi.fn();
}
if (typeof window !== 'undefined' && !globalThis.ResizeObserver) {
    vi.stubGlobal('ResizeObserver', class {
        observe() {}
        unobserve() {}
        disconnect() {}
    });
}

// every mounted wrapper is unmounted after its test, so nothing keeps running between tests
enableAutoUnmount(afterEach);

afterEach(() => {
    vi.useRealTimers();
});
