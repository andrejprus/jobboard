<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { useLanguageStore } from '@/stores/language';
import type { Place } from '@/modules/geography/searchPlaces';

const language = useLanguageStore();
const { text: t } = language;
const term = ref('');
const place = defineModel<Place | null>({ default: null });
const activePlace = computed(() => place.value ? `${place.value.kind}:${place.value.id}` : undefined);
const label = computed(() => place.value ? placeLabel(place.value) : '');
const places = shallowRef<Place[]>([]);
const loading = ref(false);
const failed = ref(false);
const options = computed(() => places.value.map((item) => ({
    value: `${item.kind}:${item.id}`, label: placeLabel(item), place: item,
})));

function placeLabel(place: Place) {
    return [...new Set([place.name, place.region?.name, place.country?.name].filter(Boolean))].join(', ');
}

const countryCode = (place: Place | null) => place?.kind === 'country' ? place.code : place?.country?.code;

watch([term, () => language.current], ([query, locale], _, onCleanup) => {
    places.value = [];
    failed.value = false;
    loading.value = query.length >= 2;
    if (!loading.value) return;
    const controller = new AbortController();
    const timer = setTimeout(async () => {
        try {
            const { searchPlaces } = await import('@/modules/geography/searchPlaces');
            if (controller.signal.aborted) return;
            const result = await searchPlaces(query, locale, controller.signal);
            if (!controller.signal.aborted) places.value = result.data;
        } catch {
            if (!controller.signal.aborted) failed.value = true;
        } finally {
            if (!controller.signal.aborted) loading.value = false;
        }
    }, 250);
    onCleanup(() => { clearTimeout(timer); controller.abort(); });
});

watch(() => language.current, async (locale, _, onCleanup) => {
    const selected = place.value;
    if (!selected) return;
    const request = new AbortController();
    onCleanup(() => request.abort());
    try {
        const { localizedPlace } = await import('@/modules/geography/searchPlaces');
        if (request.signal.aborted) return;
        const translated = await localizedPlace(selected, locale, request.signal);
        if (translated && !request.signal.aborted && place.value === selected) place.value = translated;
    } catch {
        // The current selection and its canonical name remain usable during a failed lookup.
    }
});

function choose(option: { place: Place }) {
    place.value = option.place;
    term.value = '';
}

function clear() {
    place.value = null;
    term.value = '';
}

function updateLocation(input: string) {
    if (place.value && input !== label.value) place.value = null;
    term.value = input.trim();
}
</script>

<template>
    <FormField name="location" :label="t('geography.location')" :error="failed ? t('common.reference.unavailable') : undefined">
        <FormSearchActions>
            <FormCombobox :model-value="activePlace" :selected-label="label" :options="options" :filter="false" aria-autocomplete="list"
                :placeholder="t('home.search.locationPrompt')" :aria-busy="loading || undefined" maxlength="120" clearable
                @search="updateLocation" @select="choose" @clear="clear">
                <template #prefix><UiCountryFlag :code="countryCode(place)" /></template>
                <template #option="{ option }">
                    <span class="flex items-center gap-2"><UiCountryFlag :code="countryCode(option.place)" />{{ option.label }}</span>
                </template>
                <template #empty>
                    {{ loading ? t('jobs.search.loading') : !failed && term.length >= 2 ? t('home.search.noLocations') : t('home.search.locationPrompt') }}
                </template>
            </FormCombobox>
            <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        </FormSearchActions>
    </FormField>
</template>
