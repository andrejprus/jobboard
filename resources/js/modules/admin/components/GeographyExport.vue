<script setup>
import { ref } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { exportGeography } from '@/modules/geography/api';
import { geographicName, useGeographyLabels } from '@/modules/geography/labels';
import { download } from '../download';

const props = defineProps({ country: Object });
const emit = defineEmits(['error']);
const { text } = useGeographyLabels();
const exporting = ref(false);

async function exportRows() {
    if (exporting.value) return;
    const code = props.country?.code;
    exporting.value = true;
    emit('error', false);
    try {
        const file = await exportGeography(code);
        download(file, code ? 'geography-' + code + '.csv' : 'geography.csv');
    } catch {
        emit('error', true);
    } finally {
        exporting.value = false;
    }
}
</script>

<template>
    <UiButton data-test="geography-export" size="sm" variant="secondary" icon="download" :loading="exporting"
        :loading-label="text('loading')" @click="exportRows">
        {{ text('export') }}
        <template #trailing>
            <UiFlagLabel class="geo-export-scope" :code="country?.code"
                :label="country ? geographicName(country) : text('allCountries')" />
        </template>
    </UiButton>
</template>
