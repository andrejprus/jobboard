<script setup>
import { computed, defineAsyncComponent, ref, useSlots } from 'vue';
import { descriptionIds, fieldProps, useFormControl } from './formContext';
import FormFieldControl from './FormFieldControl.vue';
import InputGroup from './InputGroup.vue';
import FormClearButton from './FormClearButton.vue';
import UiSpinner from '../feedback/UiSpinner.vue';

defineOptions({ inheritAttrs: false });
const FormCalendarAction = defineAsyncComponent(() => import('./FormCalendarAction.vue'));
const FormContactActions = defineAsyncComponent(() => import('./FormContactActions.vue'));
const props = defineProps({
    ...fieldProps, type: { type: String, default: 'text' }, clearable: { type: Boolean, default: true },
    pending: Boolean,
    isDateUnavailable: Function,
});
const [model, modifiers] = defineModel();
const emit = defineEmits(['clear']);
const slots = useSlots();
const control = useFormControl(props);
const { id, locked } = control;
const field = ref(null);
defineExpose({ focus: () => field.value?.focus() });
const typeIcons = { search: 'search', email: 'email', tel: 'phone', url: 'link', date: 'calendar', month: 'calendar', week: 'calendar', 'datetime-local': 'calendar', time: 'time', number: 'statistics', password: 'password' };
const prefixIcon = computed(() => props.icon ?? typeIcons[props.type] ?? 'edit');
const showContactActions = computed(() => !control.unavailable.value && typeof model.value === 'string' && model.value !== ''
    && (props.type === 'url' || (control.readonly.value && ['email', 'tel'].includes(props.type))));
const numeric = computed(() => props.type === 'number' || modifiers.number);
const clearableTypes = ['text', 'search', 'email', 'tel', 'url', 'password', 'number', 'date', 'time', 'datetime-local', 'month', 'week'];
const canClear = computed(() => props.clearable && clearableTypes.includes(props.type) && model.value != null && model.value !== '' && !locked.value);

function selectDate(value) {
    const input = field.value;
    if (!input || locked.value || props.pending || props.isDateUnavailable?.(value.slice(0, 10))) return;
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

function clear() {
    model.value = numeric.value ? null : '';
    field.value?.focus();
    emit('clear');
}

let pendingChange;
function update(event) {
    if (control.locked.value || event.target.composing) return;
    const value = event.target.value;
    // A controlled parent can defer applying the emitted value until after change.
    const duplicate = event.type === 'change' && pendingChange === value;
    pendingChange = event.type === 'change' ? undefined : value;
    if (duplicate) return;
    const next = numeric.value
        ? (value !== '' && Number.isFinite(Number(value)) ? Number(value) : null)
        : (modifiers.trim ? value.trim() : value);
    // Autofill can emit only change. A later blur must not repeat the same model update.
    if (!Object.is(next, model.value)) model.value = next;
}

function finishComposition(event) {
    event.target.composing = false;
    update(event);
}
</script>

<template>
    <InputGroup :icon="!slots.prefix && !slots.leading ? prefixIcon : undefined">
        <template #prefix>
            <span v-if="slots.prefix" :id="`${id}-prefix`" class="form-affix"><slot name="prefix" /></span>
        </template>
        <template v-if="$slots.leading" #leading><slot name="leading" /></template>
        <FormFieldControl :id="control.id.value" :value="model">
            <input ref="field" v-bind="{ ...$attrs, ...control.attributes($attrs, { describedBy: descriptionIds(slots.prefix && `${id}-prefix`, slots.suffix && `${id}-suffix`) }) }"
                :aria-busy="pending || control.loading.value || $attrs['aria-busy'] || undefined"
                :type="type" :value="model ?? ''" class="form-control" @input="update" @change="update" @blur="pendingChange = undefined"
                @compositionstart="$event.target.composing = true" @compositionend="finishComposition">
        </FormFieldControl>
        <template v-if="slots.suffix" #suffix><span :id="`${id}-suffix`" class="form-affix"><slot name="suffix" /></span></template>
        <template #actions>
            <UiSpinner v-if="pending" size="sm" class="form-input-spinner" />
            <slot name="before-actions" :id="id" :locked="locked" />
            <FormCalendarAction v-if="(type === 'date' || type === 'datetime-local') && !locked"
                :value="model" :with-time="type === 'datetime-local'" :disabled="pending" :described-by="control.labelId?.value"
                :min="$attrs.min" :max="$attrs.max" :step="$attrs.step" :is-date-unavailable="isDateUnavailable" @select="selectDate" />
            <FormClearButton v-if="canClear" @click="clear" />
            <slot name="actions" :id="id" :locked="locked" />
            <FormContactActions v-if="showContactActions" :type="type" :value="model" />
        </template>
    </InputGroup>
</template>
