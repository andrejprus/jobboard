import { defineComponent, h, ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';

const FieldExample = defineComponent({
    props: { args: { type: Object, required: true }, control: { type: Object, required: true }, controlSlots: Object },
    setup(props) {
        const value = ref(props.args.modelValue);
        watch(() => props.args.modelValue, (next) => { value.value = next; });
        return () => {
            const {
                fieldLabel, description, error, disabled, readonly, loading, required, invalid, modelValue, ...controlProps
            } = props.args;
            return h(FormField, { label: fieldLabel, description, error, disabled, readonly, loading, required, invalid }, {
                default: () => h(props.control, {
                    ...controlProps,
                    modelValue: value.value,
                    'onUpdate:modelValue': (next) => { value.value = next; },
                }, props.controlSlots),
            });
        };
    },
});

export function renderControl(args, { component }) {
    return {
        setup: () => () => h('div', { class: 'w-full max-w-xl' }, [h(FieldExample, { args, control: component })]),
    };
}

export function withSlots(controlSlots) {
    return (args, { component }) => ({
        setup: () => () => h('div', { class: 'w-full max-w-xl' }, [h(FieldExample, { args, control: component, controlSlots })]),
    });
}

export function fieldStates({ error, readOnly = true } = {}) {
    return (args, { component }) => ({
        setup() {
            const states = [
                ['Validation error', { error: error ?? 'Check the value and try again.', invalid: true }],
                ['Disabled', { disabled: true, description: 'This field is unavailable until editing is enabled.' }],
                ...(readOnly ? [['Read only', { readonly: true, description: 'This saved value is available for reference.' }]] : []),
                ['Loading', { loading: true, description: 'Waiting for updated form data.' }],
            ];
            return () => h('div', { class: 'grid w-full max-w-3xl gap-5 sm:grid-cols-2' }, states.map(([label, state]) =>
                h(FieldExample, {
                    key: label, control: component,
                    args: { ...args, ...state, fieldLabel: fieldName(args.fieldLabel, label) },
                }),
            ));
        },
    });
}

const fieldName = (label, state) => label ? `${label} · ${state}` : state;

export const mobile = { viewport: { value: 'mobile1', isRotated: false } };
export const smallMobile = { viewport: { value: 'mobile2', isRotated: false } };

export const workplaces = [
    { value: 'remote', label: 'Remote' },
    { value: 'hybrid', label: 'Hybrid' },
    { value: 'onsite', label: 'On site' },
    { value: 'field', label: 'Field work', disabled: true },
];

export const positions = [
    { value: 'design', label: 'Accessibility designer' },
    { value: 'backend', label: 'Backend developer' },
    { value: 'data', label: 'Data engineer' },
    { value: 'ops', label: 'Platform engineer', disabled: true },
];

export const localizedSkills = [
    { id: 8, name: 'Laravel' },
    { id: 13, name: 'Системное проектирование и оптимизация производительности' },
    { id: 21, name: 'Prieinamų naudotojo sąsajų kūrimas' },
    { id: 34, name: 'JavaScript' },
];

export const geography = {
    countries: [{ id: 1, code: 'LT', name: 'Lietuva' }, { id: 2, code: 'LV', name: 'Latvija' }],
    regions: [{ id: 11, parent_id: 1, name: 'Vilniaus apskritis' }, { id: 12, parent_id: 1, name: 'Kauno apskritis' }, { id: 21, parent_id: 2, name: 'Rīgas reģions' }],
    cities: [{ id: 101, parent_id: 11, name: 'Vilnius' }, { id: 102, parent_id: 12, name: 'Kaunas' }, { id: 201, parent_id: 21, name: 'Rīga' }],
};
