<script setup>
import { useId } from 'vue';
import { input } from '../career';

const props = defineProps({
    modelValue: { type: Object, required: true },
    fields: { type: Array, required: true },
});
const emit = defineEmits(['update:modelValue']);
const uid = useId();

function change(field, event) {
    const target = event.target;
    let value = target.value;

    if (field.type === 'checkbox') value = target.checked;
    if (field.type === 'file') value = target.files[0] ?? null;
    if (field.type === 'multi') value = [...target.selectedOptions].map((option) => Number(option.value));

    emit('update:modelValue', { ...props.modelValue, [field.key]: value });
}
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <label v-for="field in fields" :key="field.key" class="block text-sm font-medium text-slate-800"
            :class="{ 'sm:col-span-2': field.type === 'textarea' }">
            <template v-if="field.type === 'checkbox'">
                <input type="checkbox" class="mr-2 rounded border-slate-300 text-primary-700" :checked="modelValue[field.key]" @change="change(field, $event)">
                {{ field.label }}
            </template>
            <template v-else>
                {{ field.label }}
                <textarea v-if="field.type === 'textarea'" :class="input" rows="3" :maxlength="field.maxlength"
                    :value="modelValue[field.key] ?? ''" :required="field.required" @input="change(field, $event)" />
                <select v-else-if="field.type === 'select'" :class="input"
                    :value="modelValue[field.key] ?? ''" :required="field.required" @change="change(field, $event)">
                    <option value="">{{ field.required ? 'Choose…' : 'Not specified' }}</option>
                    <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
                <select v-else-if="field.type === 'multi'" class="mt-1 block min-h-26 w-full rounded-md border-slate-300 text-sm" multiple @change="change(field, $event)">
                    <option v-for="option in field.options" :key="option.value" :value="option.value"
                        :selected="(modelValue[field.key] ?? []).includes(option.value)">{{ option.label }}</option>
                </select>
                <input v-else-if="field.type === 'file'" type="file" :class="input" :accept="field.accept"
                    :required="field.required" @change="change(field, $event)">
                <input v-else :type="field.type === 'list' ? 'text' : (field.type ?? 'text')" :class="input"
                    :value="modelValue[field.key] ?? ''" :maxlength="field.maxlength" :min="field.min"
                    :list="field.suggestions?.length ? `${uid}-${field.key}` : undefined"
                    :max="field.max" :step="field.type === 'number' ? (field.step ?? 'any') : undefined"
                    :required="field.required" :placeholder="field.type === 'list' ? 'Separate items with commas' : undefined"
                    @input="change(field, $event)">
                <datalist v-if="field.suggestions?.length" :id="`${uid}-${field.key}`">
                    <option v-for="suggestion in field.suggestions" :key="suggestion.value" :value="suggestion.value">{{ suggestion.label }}</option>
                </datalist>
            </template>
        </label>
    </div>
</template>
