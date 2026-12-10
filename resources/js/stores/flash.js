import { defineStore } from 'pinia';

// Whoever pushes a one-time notice
// (the router guard, a view) does not care where it shows: every cabinet layout renders the list
// through <FlashNotice>. A notice goes away when the user dismisses it, or after it has been on
// screen for one more successful navigation (see `sweep`, called from router.afterEach).
export const useFlashStore = defineStore('flash', {
    state: () => ({
        items: [],
        lastId: 0,
    }),

    actions: {
        // type: 'info' | 'success' | 'warning' | 'error'. Pushing the same message twice shows it once.
        push(message, type = 'info', translate = false) {
            const existing = this.items.find((item) => item.message === message && item.type === type && item.translate === translate);
            if (existing) {
                existing.delivered = false;
                return existing.id;
            }
            const id = ++this.lastId;
            this.items.push({ id, type, message, translate, delivered: false });
            return id;
        },

        dismiss(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },

        clear() {
            this.items = [];
        },

        // Called after every successful navigation: what has already been shown through one
        // navigation is dropped, what was just pushed is marked as shown.
        sweep() {
            this.items = this.items.filter((item) => !item.delivered);
            this.items.forEach((item) => { item.delivered = true; });
        },
    },
});
