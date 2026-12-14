<script setup>
import { computed } from 'vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import { useLanguageStore } from '@/stores/language';
import { useSeoLabels } from './useSeoLabels';

const { detail, fieldLabel } = defineProps({
    detail: { type: Object, required: true },
    title: { type: String, required: true },
    fields: { type: Array, required: true },
    fieldLabel: { type: Function, required: true },
    valueLabel: { type: Function, required: true },
});
defineEmits(['close']);
const { text: t } = useLanguageStore();
const { valueLabel: changeValue } = useSeoLabels(detail.section);
const extraLabels = {
    version: 'admin.translations.publicationVersion',
    approved: 'admin.translations.metric.approved',
    target: 'seo_admin.fields.target_path',
    other: 'seo_admin.fields.path',
    count: 'jobForm.choice.number',
};

function label(key) {
    if (key === 'published_indexable') return `${t('common.ui.published')} · ${fieldLabel('indexable')}`;
    return Object.hasOwn(extraLabels, key) ? t(extraLabels[key]) : fieldLabel(key);
}

const changes = computed(() => Object.entries(detail.changes ?? {}).flatMap(([key, { before, after }]) => {
    if (key !== 'data') return [{ key, before, after }];
    const keys = new Set([...Object.keys(before ?? {}), ...Object.keys(after ?? {})]);
    return [...keys].filter(item => before?.[item] !== after?.[item])
        .map(item => ({ key: item, before: before?.[item], after: after?.[item] }));
}));
</script>

<template>
    <UiModal scrollable open :title="title" size="lg" @close="$emit('close')">
        <UiRegion class="space-y-4">
            <UiDescriptionList class="grid gap-3 sm:grid-cols-2">
                <UiDescriptionItem v-for="key in fields" :key="key" class="min-w-0" term-class="text-sm text-secondary"
                    value-class="wrap-anywhere" :icon="fieldIcon(key)" :label="fieldLabel(key)">
                    {{ valueLabel(key, detail[key]) }}
                </UiDescriptionItem>
                <UiDescriptionItem v-for="(value, key) in detail.context" :key="key" class="min-w-0" term-class="text-sm text-secondary"
                    value-class="wrap-anywhere" :icon="fieldIcon(key)" :label="label(key)">
                    <UiFlagLabel v-if="key === 'locale'" :locale="value" />
                    <template v-else>{{ valueLabel(key, value) }}</template>
                </UiDescriptionItem>
            </UiDescriptionList>
            <UiRegion v-for="change in changes" :key="change.key" class="space-y-2 rounded-lg border border-subtle bg-surface-muted p-3">
                <UiHeading as="h3" class="flex items-center gap-2">
                    <UiIcon :name="fieldIcon(change.key)" decorative />{{ label(change.key) }}
                </UiHeading>
                <UiDescriptionList class="grid gap-3 sm:grid-cols-2">
                    <UiDescriptionItem v-for="side in ['before', 'after']" :key="side" class="min-w-0" term-class="text-sm text-secondary"
                        value-class="whitespace-pre-wrap wrap-anywhere" :icon="side === 'before' ? 'history' : 'forward'" :label="t(`seo_admin.${side}`)">
                        <UiFlagLabel v-if="change.key === 'locale' && change[side]" :locale="change[side]" />
                        <template v-else>{{ changeValue(change.key, change[side]) }}</template>
                    </UiDescriptionItem>
                </UiDescriptionList>
            </UiRegion>
        </UiRegion>
    </UiModal>
</template>
