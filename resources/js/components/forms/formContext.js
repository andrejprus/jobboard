import { computed, inject, useId } from 'vue';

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

    function attributes(attrs = {}, options = {}) {
        const { describedBy, errorId, labelId } = options;
        const announcedError = errorId || field?.errorId.value;

        return {
            id: id.value,
            name: name.value,
            disabled: unavailable.value,
            readonly: readonly.value,
            required: required.value,
            'aria-busy': loading.value || attrs['aria-busy'] || undefined,
            'aria-invalid': invalid.value || !!errorId || attrs['aria-invalid'] || undefined,
            'aria-errormessage': announcedError || attrs['aria-errormessage'],
            'aria-describedby': descriptionIds(field?.descriptionId.value, announcedError, attrs['aria-describedby'], describedBy),
            'aria-labelledby': descriptionIds(labelId, attrs['aria-labelledby']),
        };
    }

    return { id, name, disabled, readonly, loading, required, invalid, unavailable, locked, attributes, labelId: field?.labelId };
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
