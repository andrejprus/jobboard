<script setup>
import { computed, useTemplateRef } from 'vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiText from '@/components/ui/UiText.vue';
import { LocationKind } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { useGeographyLabels } from '../labels';

const props = defineProps({
    query: String, kind: String, status: String, picked: Object, matches: { type: Object, required: true },
    canReset: Boolean,
});
const emit = defineEmits(['change', 'choose', 'reset']);
const { text } = useGeographyLabels();
const { text: t } = useLanguageStore();
const search = useTemplateRef('search');
const types = computed(() => [
    { value: LocationKind.Country, label: text('countries'), icon: 'website' },
    { value: LocationKind.Region, label: text('regions'), icon: 'map' },
    { value: LocationKind.City, label: text('cities'), icon: 'location' },
]);
const statuses = computed(() => [
    { value: '1', label: text('active'), icon: 'status-active' },
    { value: '0', label: text('inactive'), icon: 'status-blocked' },
]);

function reset() {
    if (!props.canReset) return;
    emit('reset');
    search.value?.focus(false);
}

function searchFor(query) {
    // A long open tree can collapse into a short results page. Keep the path above the field visible.
    if (!props.query && query) {
        const path = document.querySelector('.admin-main .workspace-trail');
        const toolbar = document.querySelector('.admin-topbar');
        if (path && toolbar && path.getBoundingClientRect().top < toolbar.getBoundingClientRect().bottom) {
            path.scrollIntoView?.({ block: 'start', behavior: 'instant' });
        }
    }
    emit('change', { query });
}
</script>

<template>
    <UiForm validation-route="audience.admin.geography.search" :aria-label="text('search')" class="geo-filters"
        :validation-values="{ q: query, kind: kind || undefined, is_active: status || undefined }">
        <FormField icon="search" id="admin-geography-search" name="q" :label="text('search')">
            <FormCombobox ref="search" :model-value="picked?.value" :selected-label="picked?.label ?? query"
                :clearable-selection="Boolean(query)" :options="matches.options" :options-loading="matches.pending"
                :filter="false" aria-autocomplete="list" :placeholder="text('searchHint')" maxlength="100"
                @search="searchFor" @select="emit('choose', $event)">
                <template #prefix><UiCountryFlag :code="picked?.code" /></template>
                <template #option="{ option }">
                    <UiFlagLabel :code="option.code">
                        <UiText as="span" inherit class="block">{{ option.label }}</UiText>
                        <UiText as="span" inherit class="block text-xs text-muted">{{ option.description }}</UiText>
                    </UiFlagLabel>
                </template>
                <template #empty>{{ text(matches.pending ? 'loading' : matches.failed ? 'fetchError' : 'empty') }}</template>
            </FormCombobox>
        </FormField>
        <FormField icon="map" name="kind" :label="text('kind')">
            <FormSelect :model-value="kind" :options="types" :placeholder="text('allKinds')"
                @update:model-value="emit('change', { kind: $event })" />
        </FormField>
        <FormField icon="status-active" name="is_active" :label="t('common.ui.status')">
            <FormSelect :model-value="status" :options="statuses" :placeholder="t('common.ui.all-statuses')"
                @update:model-value="emit('change', { status: $event })" />
        </FormField>
        <UiIconButton data-test="geography-reset" variant="secondary" icon="lucide:rotate-ccw"
            :label="t('admin.translations.clearFilters')" :disabled="!canReset" @click="reset" />
    </UiForm>
</template>
