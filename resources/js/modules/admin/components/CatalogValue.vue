<script setup>
import { computed } from 'vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { useLanguageStore } from '@/stores/language';
import { readableValue, statusGroups } from '../workbench';

const props = defineProps({
    kind: { type: String, required: true },
    field: { type: String, required: true },
    value: [String, Number, Boolean],
});
const language = useLanguageStore();
const label = computed(() => readableValue(props.field, props.value, language, props.field === 'status' ? statusGroups[props.kind] : undefined));
const status = computed(() => typeof props.value === 'string' && props.value && (props.field === 'status' || props.field.endsWith('_status')));
</script>

<template>
  <UiStatusBadge v-if="status" :status="value" :label="label" class="admin-record-status" />
  <strong v-else-if="['name', 'title', 'job'].includes(field)" class="font-semibold text-strong">{{ label }}</strong>
  <time v-else-if="field.endsWith('_at') && value" :datetime="value" class="tabular-nums">{{ label }}</time>
  <bdi v-else-if="field === 'email' || field === 'website'" dir="ltr">{{ label }}</bdi>
  <template v-else>{{ label }}</template>
</template>
