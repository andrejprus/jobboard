import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

// Behaviour for a button that opens a panel (user menu, mobile navigation drawer):
//   - Escape closes it and puts the focus back on the button,
//   - a pointer press outside `root` closes it,
//   - keyboard focus moving to something outside `root` closes it (focus that merely vanishes,
//     e.g. a click on plain text in Safari, does not),
//   - `trap: true` keeps Tab inside `root` while open (for modal drawers).
// Bind `root` (the element holding button and panel) and `toggle` (the button) with template refs.
export const FOCUSABLE = 'a[href], button, input, select, textarea, summary, [contenteditable="true"], [tabindex]';

export function focusableIn(container) {
    const hasLayout = container.getClientRects().length > 0;
    return [...container.querySelectorAll(FOCUSABLE)].filter((element) => {
        if (element.matches(':disabled, input[type="hidden"]') || (element.hasAttribute('tabindex') && element.tabIndex < 0)
            || element.closest('[hidden], [inert], [aria-hidden="true"]')) return false;

        return !hasLayout || (element.getClientRects().length > 0 && getComputedStyle(element).visibility === 'visible');
    });
}

export function useDisclosure({ trap = false } = {}) {
    const open = ref(false);
    const root = ref(null);
    const toggle = ref(null);

    function show() {
        open.value = true;
    }

    function hide({ restoreFocus = false } = {}) {
        if (!open.value) return;
        open.value = false;
        if (restoreFocus) nextTick(() => toggle.value?.focus());
    }

    function flip() {
        if (open.value) hide();
        else show();
    }

    function onKeydown(event) {
        if (!open.value) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            hide({ restoreFocus: true });
        } else if (trap && event.key === 'Tab' && root.value) {
            const items = focusableIn(root.value);
            if (items.length === 0) return;
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    }

    function onPointerDown(event) {
        if (open.value && !trap && root.value && !root.value.contains(event.target)) hide();
    }

    function onFocusIn(event) {
        if (open.value && !trap && root.value && !root.value.contains(event.target)) hide();
    }

    function onResize() {
        if (open.value && toggle.value && !toggle.value.getClientRects().length) hide();
    }

    onMounted(() => {
        document.addEventListener('keydown', onKeydown);
        document.addEventListener('pointerdown', onPointerDown);
        document.addEventListener('focusin', onFocusIn);
        window.addEventListener('resize', onResize);
    });

    onBeforeUnmount(() => {
        document.removeEventListener('keydown', onKeydown);
        document.removeEventListener('pointerdown', onPointerDown);
        document.removeEventListener('focusin', onFocusIn);
        window.removeEventListener('resize', onResize);
    });

    return { open, root, toggle, show, hide, flip };
}
