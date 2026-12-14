<script setup lang="ts">
import { computed, inject, nextTick, onScopeDispose, ref, shallowRef, useId, useTemplateRef, watch } from 'vue';
import {
    EditableArea, EditableCancelTrigger, EditableEditTrigger, EditableInput, EditablePreview,
    EditableRoot, EditableSubmitTrigger,
} from 'reka-ui';
import { apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { IconName } from '../icons/registry';
import UiButton from '../ui/UiButton.vue';
import FormFieldControl from './FormFieldControl.vue';
import FormField from './FormField.vue';
import InputGroup from './InputGroup.vue';
import UiForm from './UiForm.vue';
import { liveFormKey } from './liveValidation';
import '../../../scss/components/_editable.scss';

const props = defineProps<{
    modelValue: string;
    label: string;
    name: string;
    icon: IconName;
    save: (value: string) => Promise<string>;
    validationRoute?: string;
    validationRouteParams?: object;
    required?: boolean;
    maxlength?: number;
    disabled?: boolean;
    readonly?: boolean;
    editLabel?: string;
    saveLabel?: string;
    placeholder?: string;
    embedded?: boolean;
}>();
const emit = defineEmits<{ saved: [value: string]; editing: [editing: boolean] }>();
const { text: t } = useLanguageStore();
const id = useId();
const root = useTemplateRef('root');
const area = useTemplateRef<HTMLDivElement>('area');
const parent = inject(liveFormKey, null);
const embedded = computed(() => props.embedded || Boolean(parent));
const current = ref(props.modelValue);
const draft = ref(current.value);
const editing = ref(false);
const pending = ref(false);
const failure = shallowRef<{ reason?: unknown }>();
const attempted = ref(false);
const saved = ref(false);
const locked = computed(() => props.disabled || props.readonly);
const editText = computed(() => (props.editLabel || t('common.ui.edit')) + ' · ' + (current.value || props.label));
const saveText = computed(() => failure.value ? t('common.retry') : props.saveLabel || t('components.editable.save'));
const error = computed(() => {
    if (failure.value) {
        const { reason } = failure.value;
        if (reason == null) return t('errors.saveFailed');
        return apiValidationErrors(reason)[props.name]?.[0] || errorMessage(reason);
    }
    if (!attempted.value) return '';
    if (props.required && !draft.value.trim()) return t('components.validation.required');
    if (props.maxlength && draft.value.length > props.maxlength) {
        return t('components.validation.maxLength', undefined, { max: props.maxlength });
    }
    return '';
});
let disposed = false;
onScopeDispose(() => { disposed = true; });
watch(() => props.modelValue, value => {
    current.value = value;
    if (!editing.value) draft.value = value;
});

function input() {
    return area.value?.querySelector<HTMLInputElement>('[data-test="editable-input"]');
}

function stateChanged(state: 'edit' | 'submit' | 'cancel') {
    // Reka also cancels on outside focus. Only an explicit cancel may discard a draft.
    if (state !== 'edit') {
        if (editing.value) root.value?.edit();
        return;
    }
    if (editing.value || locked.value) return;
    saved.value = false;
    editing.value = true;
    emit('editing', true);
    nextTick(() => {
        input()?.focus();
        input()?.select();
    });
}

let waitingForFocus = false;

function focusTrigger() {
    const button = area.value?.querySelector<HTMLButtonElement>('[data-test="editable-edit"]');
    waitingForFocus = !!button?.disabled;
    if (!waitingForFocus && document.activeElement === document.body) button?.focus();
}

watch(locked, disabled => {
    if (!disabled && waitingForFocus) focusTrigger();
}, { flush: 'post' });

function close() {
    if (pending.value || !editing.value) return;
    editing.value = false;
    attempted.value = false;
    failure.value = undefined;
    draft.value = current.value;
    root.value?.cancel();
    emit('editing', false);
    nextTick(focusTrigger);
}

function change(event: Event) {
    draft.value = (event.target as HTMLInputElement).value;
    failure.value = undefined;
}

function keydown(event: KeyboardEvent) {
    if (event.key !== 'Enter' && event.key !== 'Escape') return;
    event.stopPropagation();
    if (event.isComposing || event.keyCode === 229) return;
    event.preventDefault();
    if (event.key === 'Escape') close();
    else if (!event.repeat) requestSave();
}

function requestSave() {
    if (locked.value || pending.value || !editing.value) return;
    if (embedded.value) void commit();
    else input()?.form?.requestSubmit();
}

async function commit() {
    if (locked.value || pending.value || !editing.value) return;
    failure.value = undefined;
    attempted.value = true;
    if (error.value) {
        input()?.focus();
        return;
    }
    const value = draft.value.trim();
    if (value === current.value) return close();
    pending.value = true;
    try {
        const result = await props.save(value);
        if (disposed) return;
        if (typeof result !== 'string' || (props.required && !result.trim())) {
            failure.value = {};
        } else {
            current.value = result;
            saved.value = true;
            emit('saved', result);
        }
    } catch (reason) {
        if (!disposed) failure.value = { reason };
    } finally {
        pending.value = false;
    }
    if (failure.value) await nextTick(() => input()?.focus());
    else if (!disposed) close();
}
</script>

<template>
    <EditableRoot ref="root" :id="id" :model-value="draft" :max-length="maxlength" :placeholder="placeholder"
        :disabled="!editing && locked" :readonly="pending || locked" :activation-mode="$slots.preview ? 'none' : 'dblclick'"
        submit-mode="none" @update:state="stateChanged" @submit="requestSave">
        <EditableArea as-child>
            <div ref="area" class="form-editable" :aria-busy="pending || undefined">
                <template v-if="!editing">
                    <EditablePreview as="div" :tabindex="-1" class="form-editable__preview">
                        <slot name="preview" :value="current">{{ current || placeholder }}</slot>
                    </EditablePreview>
                    <EditableEditTrigger v-if="!readonly" as-child :aria-label="editText">
                        <UiButton data-test="editable-edit" variant="ghost" icon="edit" size="sm" :disabled="disabled" :aria-label="editText" />
                    </EditableEditTrigger>
                </template>
                <component :is="embedded ? 'div' : UiForm" v-else class="grid min-w-0 w-full gap-2" @keydown.esc.capture="keydown"
                    v-bind="embedded ? {} : { validationRoute, validationRouteParams, onSubmit: commit }">
                    <FormField :id="id" v-slot="{ controlProps }" :name="name" :label="label" :required="required"
                        :icon="icon" :readonly="pending || locked" :local-error="error">
                        <InputGroup :icon="icon" :invalid="!!error">
                            <FormFieldControl :id="id" :value="draft">
                                <EditableInput v-bind="controlProps" class="form-control" data-test="editable-input"
                                    @input="change" @keydown.enter.capture="keydown" />
                            </FormFieldControl>
                        </InputGroup>
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <EditableSubmitTrigger as-child :aria-label="saveText">
                            <UiButton data-test="editable-save" size="sm" icon="save" :loading="pending"
                                :loading-label="t('common.saving')" :disabled="locked">{{ saveText }}</UiButton>
                        </EditableSubmitTrigger>
                        <EditableCancelTrigger as-child :aria-label="t('components.editable.cancel')">
                            <UiButton data-test="editable-cancel" variant="secondary" size="sm" icon="close" :disabled="pending"
                                @click="close">{{ t('components.editable.cancel') }}</UiButton>
                        </EditableCancelTrigger>
                    </div>
                </component>
                <span class="sr-only" aria-live="polite">{{ saved ? t('components.editable.saved') : '' }}</span>
            </div>
        </EditableArea>
    </EditableRoot>
</template>
