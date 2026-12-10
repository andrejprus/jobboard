<script setup>
import { useLanguageStore } from '@/stores/language';
import { useId } from 'vue';
import { input } from '../../../composables/candidateWorkspace';
import FormError from '@/components/forms/FormError.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';

const props = defineProps({
    modelValue: { type: Object, required: true },
    fields: { type: Array, required: true },
    errors: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);
const uid = useId();
const validation = useFieldValidation(() => props.errors);

function change(field, event) {
    const target = event.target;
    let value = target.value;

    if (field.type === 'checkbox') value = target.checked;
    if (field.type === 'file') value = target.files[0] ?? null;
    if (field.type === 'multi') value = [...target.selectedOptions].map((option) => Number(option.value));

    emit('update:modelValue', { ...props.modelValue, [field.key]: value });
}

const { text: uiText } = useLanguageStore();
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div v-for="field in fields" :key="field.key" :class="{ 'sm:col-span-2': field.type === 'textarea' }">
          <label class="block text-sm font-medium text-strong">
            <template v-if="field.type === 'checkbox'">
                <input type="checkbox" class="mr-2 rounded border-control text-info" v-bind="validation.attrs(field.key)" :checked="modelValue[field.key]" @change="change(field, $event)">
                {{ field.label }}
            </template>
            <template v-else>
                {{ field.label }}
                <textarea v-if="field.type === 'textarea'" :class="input" v-bind="validation.attrs(field.key)" rows="3" :maxlength="field.maxlength"
                    :value="modelValue[field.key] ?? ''" :required="field.required" @input="change(field, $event)" />
                <select v-else-if="field.type === 'select'" :class="input" v-bind="validation.attrs(field.key)"
                    :value="modelValue[field.key] ?? ''" :required="field.required" @change="change(field, $event)">
                    <option value="">{{ field.required ? uiText('candidate.ui.choose') : uiText('candidate.ui.not-specified') }}</option>
                    <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <select v-else-if="field.type === 'multi'" class="form-control mt-1" multiple v-bind="validation.attrs(field.key)" @change="change(field, $event)">
                    <option v-for="option in field.options" :key="option.value" :value="option.value"
                        :selected="(modelValue[field.key] ?? []).includes(option.value)">{{ option.label }}</option>
                </select>
                <input v-else-if="field.type === 'file'" type="file" :class="input" :accept="field.accept" v-bind="validation.attrs(field.key)"
                    :required="field.required" @change="change(field, $event)">
                <input v-else :type="field.type === 'list' ? 'text' : (field.type ?? 'text')" :class="input" v-bind="validation.attrs(field.key)"
                    :value="modelValue[field.key] ?? ''" :maxlength="field.maxlength" :min="field.min"
                    :list="field.suggestions?.length ? `${uid}-${field.key}` : undefined"
                    :max="field.max" :step="field.type === 'number' ? (field.step ?? 'any') : undefined"
                    :required="field.required" :placeholder="field.type === 'list' ? uiText('candidate.ui.separate-items-with-commas') : undefined"
                    @input="change(field, $event)">
                <datalist v-if="field.suggestions?.length" :id="`${uid}-${field.key}`">
                    <option v-for="suggestion in field.suggestions" :key="suggestion.value" :value="suggestion.value">{{ suggestion.label }}</option>
                </datalist>
            </template>
          </label>
          <FormError :id="validation.id(field.key)" :messages="validation.messages(field.key)" />
        </div>
    </div>
</template>
