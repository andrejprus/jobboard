import { computed, nextTick, onMounted, onScopeDispose, ref } from 'vue';

export function useFloatingState(props, emit) {
    const internal = ref(false);
    const root = ref(null);
    const trigger = ref(null);
    const open = computed(() => props.open ?? internal.value);

    function set(next, restore = false) {
        if (next === open.value || (next && (props.disabled || props.readonly))) return;
        internal.value = next;
        emit('update:open', next);
        if (!next && restore) nextTick(() => trigger.value?.querySelector('button, a[href], [tabindex]')?.focus());
    }

    function outside(event) {
        if (open.value && root.value && !root.value.contains(event.target)) set(false);
    }

    function escape(event) {
        if (open.value && root.value?.contains(event.target) && event.key === 'Escape') {
            event.preventDefault();
            set(false, true);
        }
    }

    onMounted(() => {
        document.addEventListener('pointerdown', outside);
        document.addEventListener('focusin', outside);
        document.addEventListener('keydown', escape);
    });
    onScopeDispose(() => {
        document.removeEventListener('pointerdown', outside);
        document.removeEventListener('focusin', outside);
        document.removeEventListener('keydown', escape);
    });

    return { open, root, trigger, set };
}
