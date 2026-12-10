import { computed, nextTick, onMounted, onScopeDispose, ref } from 'vue';

export function useFloatingState(props, emit) {
    const internal = ref(false);
    const root = ref(null);
    const trigger = ref(null);
    const open = computed(() => props.open ?? internal.value);
    let pointerInside = false;

    function set(next, restore = false) {
        if (next === open.value || (next && (props.disabled || props.readonly))) return;
        internal.value = next;
        emit('update:open', next);
        if (!next && restore) nextTick(() => trigger.value?.querySelector('button, a[href], [tabindex]')?.focus());
    }

    function outside(event) {
        if (open.value && root.value && !root.value.contains(event.target)) set(false);
    }

    function pointerDown(event) {
        pointerInside = Boolean(root.value?.contains(event.target));
        if (!pointerInside) outside(event);
    }

    function pointerEnd() {
        pointerInside = false;
    }

    function focusOutside(event) {
        // WebKit can focus the enclosing landmark while a checkbox is being clicked.
        if (!pointerInside) outside(event);
    }

    function escape(event) {
        if (open.value && root.value?.contains(event.target) && event.key === 'Escape') {
            event.preventDefault();
            set(false, true);
        }
    }

    onMounted(() => {
        document.addEventListener('pointerdown', pointerDown);
        document.addEventListener('pointerup', pointerEnd);
        document.addEventListener('pointercancel', pointerEnd);
        document.addEventListener('focusin', focusOutside);
        document.addEventListener('keydown', escape);
    });
    onScopeDispose(() => {
        document.removeEventListener('pointerdown', pointerDown);
        document.removeEventListener('pointerup', pointerEnd);
        document.removeEventListener('pointercancel', pointerEnd);
        document.removeEventListener('focusin', focusOutside);
        document.removeEventListener('keydown', escape);
    });

    return { open, root, trigger, set };
}
