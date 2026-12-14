import { computed, inject, onBeforeUnmount, onMounted, useId, watch } from 'vue';
import { injectFieldRootContext } from 'reka-ui';

export const formFieldKey = Symbol('form field');
/** @type {import('vue').InjectionKey<ReturnType<typeof useFormControl> & { excluded: Map<symbol, unknown>, sync: (value: unknown, checked: boolean) => void }>} */
export const checkboxGroupKey = Symbol('checkbox group');
export const selectSearchKey = Symbol('searchable select');

/** @type {import('vue').PropType<string | number | boolean | null>} */
export const selectionValueType = [String, Number, Boolean];

export const fieldProps = {
    id: String,
    name: String,
    icon: String,
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
    required: Boolean,
    invalid: Boolean,
};

export function descriptionIds(...values) {
    return [...new Set(values.flatMap((value) => typeof value === 'string' ? value.trim().split(/\s+/).filter(Boolean) : []))].join(' ') || undefined;
}

export function useFormControl(props) {
    const field = inject(formFieldKey, null);
    const generatedId = useId();
    const id = computed(() => props.id || field?.id.value || generatedId);
    const name = computed(() => props.name ?? field?.name.value);
    const disabled = computed(() => props.disabled || field?.disabled.value || false);
    const readonly = computed(() => props.readonly || field?.readonly.value || false);
    const loading = computed(() => props.loading || field?.loading.value || false);
    const required = computed(() => props.required || field?.required.value || false);
    const invalid = computed(() => props.invalid || field?.invalid.value || false);
    const unavailable = computed(() => disabled.value || loading.value);
    const locked = computed(() => unavailable.value || readonly.value);

    function feedback(attrs = {}, options = {}) {
        const { describedBy, errorId } = options;
        const announcedError = errorId || field?.errorId.value || attrs['aria-errormessage'];
        return {
            'aria-busy': loading.value || attrs['aria-busy'] || undefined,
            'aria-invalid': invalid.value || !!errorId || attrs['aria-invalid'] || undefined,
            'aria-errormessage': announcedError,
            'aria-describedby': descriptionIds(field?.descriptionId.value, field?.errorId.value, announcedError, attrs['aria-describedby'], describedBy),
        };
    }

    function attributes(attrs = {}, options = {}) {
        return {
            id: id.value,
            name: name.value,
            disabled: unavailable.value,
            readonly: readonly.value,
            required: required.value,
            ...feedback(attrs, options),
            'aria-labelledby': descriptionIds(options.labelId, attrs['aria-labelledby']),
        };
    }

    return { id, name, disabled, readonly, loading, required, invalid, unavailable, locked, feedback, attributes, labelId: field?.labelId };
}

// Only the primary control participates. Search queries and secondary actions
// must not replace the submitted selection or the element a label focuses.
export function useCompositeField(control, elementGetter, valueGetter, hasError = () => false) {
    const field = inject(formFieldKey, null);
    const context = injectFieldRootContext(null);
    const primary = () => field && control.id.value === field.id.value;
    let unregister;
    if (context && field) {
        const register = () => {
            unregister?.();
            unregister = primary() ? context.registerControl({
                id: () => control.id.value,
                element: elementGetter,
                getValue: valueGetter,
                required: () => control.required.value,
            }) : undefined;
        };
        watch(() => primary() && hasError(), (invalid, previous) => {
            if (primary() || previous) field.localInvalid.value = invalid;
        }, { immediate: true });
        onMounted(register);
        onBeforeUnmount(() => {
            if (unregister) field.localInvalid.value = false;
            unregister?.();
        });
        watch(primary, register, { flush: 'post' });
        watch(valueGetter, value => {
            if (unregister) context.handleControlInput({ value });
        }, { flush: 'post' });
    }
    return {
        onFocus: () => { if (unregister) context.handleControlFocus(); },
        onBlur: () => { if (unregister) context.handleControlBlur(); },
    };
}

export function optionList(options) {
    return options.map((option) => typeof option === 'object' && option !== null
        ? { ...option, value: Object.hasOwn(option, 'value') ? option.value : option.id ?? option.code, label: String(option.label ?? option.name ?? option.value ?? '') }
        : { value: option, label: String(option ?? '') });
}

// Keep native option order across fragments and optgroups, including disabled entries.
export function slotOptions(nodes, disabled = false) {
    return nodes.flatMap(({ type, props: attrs, children }) => {
        const locked = disabled || attrs?.disabled === '' || Boolean(attrs?.disabled);
        if (type !== 'option') return Array.isArray(children) ? slotOptions(children, locked) : [];
        return [{ value: attrs?.value, label: String(attrs?.label ?? children ?? attrs?.value ?? ''), disabled: locked }];
    });
}
