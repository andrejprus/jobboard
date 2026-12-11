<script setup lang="ts">
import { nextTick } from 'vue';
import { FormField, FormLocationSelect } from '@/components/forms';
import { UiButton, UiHeading } from '@/components/ui';
import { useLanguageStore } from '@/stores/language';
import type { JobEditorWorkplace } from '@/types/openapi.generated';
import { fieldId } from '../../schemas/jobFormFields';

const locations = defineModel<JobEditorWorkplace[]>({ required: true });
const props = defineProps<{ errors: Record<string, string[]> }>();
const { text: t } = useLanguageStore();
const limit = 9;
const path = (index: number) => `additional_locations.${index}`;
const fields = ['country', 'region_id', 'city_id', 'city_name'];

function locationErrors(index: number) {
    const root = path(index);
    return [...(props.errors[root] ?? []), ...fields.flatMap(field => props.errors[`${root}.${field}`] ?? [])];
}

async function add() {
    if (locations.value.length >= limit) return;
    const index = locations.value.length;
    locations.value = [...locations.value, { country: null, region_id: null, city_id: null }];
    await nextTick();
    document.getElementById(fieldId(path(index) + '.country'))?.focus();
}

async function remove(index: number) {
    locations.value = locations.value.filter((_, position) => position !== index);
    await nextTick();
    document.getElementById(fieldId(index < locations.value.length ? path(index) + '.country' : 'additional_locations'))?.focus();
}

function select(index: number, { country, region, city }: { country: string | null; region: number | null; city: number | null }) {
    locations.value = locations.value.map((place, position) => position === index
        ? { country, region_id: region, city_id: city, city_name: place.city_id === city ? place.city_name : null }
        : place);
}

function nameCity(index: number, { city }: { city?: { id: number; native_name?: string; name: string } | null }) {
    const place = locations.value[index];
    if (city && city.id === place?.city_id) {
        const name = city.native_name || city.name;
        if (place.city_name !== name) locations.value = locations.value.map((row, position) =>
            position === index ? { ...row, city_name: name } : row);
    }
}
</script>

<template>
    <section class="grid gap-3" aria-labelledby="job-form-workplaces-heading">
        <UiHeading as="h3" id="job-form-workplaces-heading" size="sm">{{ t('jobForm.location.additional') }}</UiHeading>
        <p v-if="errors.additional_locations?.length" class="text-sm text-danger" role="alert">{{ errors.additional_locations.join(' ') }}</p>
        <div v-for="(place, index) in locations" :key="index" class="grid gap-2">
            <FormField :id="fieldId(path(index) + '.country')" :error="locationErrors(index)" required>
                <FormLocationSelect :model-value="{ country: place.country, region: place.region_id, city: place.city_id }"
                    :label="t('jobForm.location.additionalNumber', undefined, { number: index + 1 })"
                    :region-id="fieldId(path(index) + '.region_id')" :city-id="fieldId(path(index) + '.city_id')"
                    @update:model-value="select(index, $event)" @selection-change="nameCity(index, $event)" />
            </FormField>
            <UiButton icon="delete" variant="ghost" class="justify-self-start"
                :aria-label="t('common.actions.removeNamed', undefined, { name: t('jobForm.location.additionalNumber', undefined, { number: index + 1 }) })"
                @click="remove(index)">{{ t('common.ui.remove') }}</UiButton>
        </div>
        <UiButton icon="add" :id="fieldId('additional_locations')" variant="secondary" class="justify-self-start"
            :disabled="locations.length >= limit" @click="add">{{ t('jobForm.location.add') }}</UiButton>
    </section>
</template>
