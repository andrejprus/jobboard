import { computed, ref, useId } from 'vue';

// Both APIs accept an optional controlled value. Keep the existing trigger slot
// attributes while Reka wires the trigger events, focus and outside interactions.
export function useFloatingPanel(props, emit, popup) {
    const triggerId = useId();
    const id = useId();
    const local = ref(false);
    const open = computed(() => props.open ?? local.value);
    const locked = computed(() => props.disabled || props.readonly);
    const triggerAttrs = computed(() => ({
        id: triggerId,
        'aria-haspopup': popup,
        'aria-expanded': open.value,
        'aria-controls': open.value ? id : undefined,
        'aria-disabled': locked.value || undefined,
    }));
    const position = computed(() => {
        const [side, align = 'center'] = props.placement.split('-');
        return { side, align, sideOffset: 8, collisionPadding: 8 };
    });

    function setOpen(value) {
        if (value === open.value || (value && locked.value)) return;
        local.value = value;
        emit('update:open', value);
    }

    // Reka dismisses its own layer. Prevent the browser from also cancelling
    // a containing native dialog with this same Escape key.
    function escape(event) {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (!event.isComposing) setOpen(false);
    }

    return { id, open, locked, triggerAttrs, position, setOpen, close: () => setOpen(false), escape };
}
