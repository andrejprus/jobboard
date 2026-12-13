<script setup>
import { computed } from 'vue';
import UiIcon from '../icons/UiIcon.vue';
import { fieldProps, useFormControl } from './formContext';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    label: String,
    input: { type: Object, required: true },
    inputAttrs: { type: Object, required: true },
    legendIcon: { type: String, required: true },
    fieldIcon: { type: String, required: true },
    bounds: { type: Array, required: true },
});
const model = defineModel({ type: Object });
const { id, name, labelId, unavailable, readonly, loading, invalid, required } = useFormControl(props);
const fields = computed(() => props.bounds.map((bound, index) => ({
    ...bound,
    id: index ? `${id.value}-${bound.key}` : id.value,
    name: bound.name || (name.value ? `${name.value}[${bound.key}]` : undefined),
})));

function update(key, value) {
    model.value = { ...model.value, [key]: value };
}
</script>

<template>
    <fieldset class="form-stack" :aria-labelledby="label ? undefined : labelId">
        <legend v-if="label" class="form-legend"><UiIcon :name="legendIcon" class="me-1" decorative /> {{ label }}</legend>
        <div class="form-grid">
            <div v-for="field in fields" :key="field.key" class="form-stack">
                <label :for="field.id" class="form-label"><UiIcon :name="fieldIcon" class="me-1" decorative /> {{ field.label }}</label>
                <component :is="input" v-bind="inputAttrs" :id="field.id" :name="field.name" :min="field.min" :max="field.max"
                    :disabled="unavailable" :readonly="readonly" :loading="loading" :invalid="invalid" :required="required"
                    :model-value="model?.[field.key]" @update:model-value="update(field.key, $event)" />
            </div>
        </div>
    </fieldset>
</template>
