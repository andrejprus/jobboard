<script setup>
import UiModal from '@/components/overlays/UiModal.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';

defineProps({ detail: Object, title: String, fields: Array, fieldLabel: Function, valueLabel: Function });
defineEmits(['close']);
</script>

<template>
    <UiModal scrollable :open="!!detail" :title="title" size="lg" @close="$emit('close')">
        <UiDescriptionList v-if="detail" class="grid gap-3 sm:grid-cols-2">
            <UiDescriptionItem v-for="key in fields" :key="key" class="min-w-0" term-class="text-sm text-secondary"
                value-class="wrap-anywhere" :icon="fieldIcon(key)" :label="fieldLabel(key)">
                <UiFlagLabel v-if="key === 'locale'" :locale="detail[key]" :label="valueLabel(key, detail[key])" />
                <template v-else>{{ valueLabel(key, detail[key]) }}</template>
            </UiDescriptionItem>
        </UiDescriptionList>
        <pre v-if="detail?.changes || detail?.context"
            class="mt-4 whitespace-pre-wrap wrap-anywhere rounded-lg border border-subtle bg-surface-muted p-3 text-sm">{{ JSON.stringify(detail.changes ?? detail.context, null, 2) }}</pre>
    </UiModal>
</template>
