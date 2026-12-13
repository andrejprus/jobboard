<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { useOptionSearch } from '@/components/forms/useOptionSearch';
import { useLanguageStore } from '@/stores/language';
import type { CityScope, Place } from '@/modules/geography/searchPlaces';

const props = defineProps<{ scope?: CityScope; allowCustomValue?: boolean; current?: { key: string; label: string; country?: string } }>();
const emit = defineEmits<{ selected: [place: Place | null]; search: [value: string | null] }>();
const language = useLanguageStore();
const { text: t } = language;
const prompt = computed(() => props.scope ? t('geography.chooseCity') : t('home.search.locationPrompt'));
const term = ref('');
const place = defineModel<Place | null>({ default: null });
const activePlace = computed(() => place.value ? `${place.value.kind}:${place.value.id}` : props.current?.key);
const label = computed(() => place.value ? placeLabel(place.value) : props.current?.label ?? '');
const { rows: places, loading, failed } = useOptionSearch<Place>([term, () => language.current, () => props.scope], () => {
    const query = term.value;
    if (query.length < 2) return;
    const locale = language.current;
    const scope = props.scope;
    return {
        delay: 250,
        async fetch(signal) {
            const { searchPlaces } = await import('@/modules/geography/searchPlaces');
            if (signal.aborted) return { items: [] };
            const result = await searchPlaces(query, locale, signal, scope);
            return { items: result.data };
        },
    };
});
const options = computed(() => places.value.map((item) => ({
    value: `${item.kind}:${item.id}`, label: placeLabel(item), place: item,
})));

function placeLabel(place: Place) {
    return [...new Set([place.name, place.region?.name, place.country?.name].filter(Boolean))].join(', ');
}

const countryCode = (place: Place | null) => place?.kind === 'country' ? place.code : place?.country?.code;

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
    emit('selected', option.place);
}

function clear() {
    place.value = null;
    term.value = '';
    emit('selected', null);
}

function cancel() {
    term.value = '';
    emit('search', null);
}

watch(() => props.current?.key, () => { term.value = ''; });

function updateLocation(input: string) {
    if (place.value && input !== label.value) place.value = null;
    term.value = input.trim();
    emit('search', term.value);
}
</script>

<template>
    <FormField name="location" :label="scope ? t('geography.city') : t('geography.location')" icon="location" :error="failed ? t('common.reference.unavailable') : undefined">
        <FormSearchActions>
            <FormCombobox icon="location" :model-value="activePlace" :selected-label="label" :options="options" :filter="false" aria-autocomplete="list"
                :placeholder="prompt" :minimum-search="2" :options-loading="loading" :aria-busy="loading || undefined" maxlength="120" clearable
                :allow-custom-value="allowCustomValue" @cancel="cancel" @search="updateLocation" @select="choose" @clear="clear">
                <template #prefix>
                    <UiCountryFlag :code="countryCode(place) ?? current?.country"><UiIcon name="location" size="inline" /></UiCountryFlag>
                </template>
                <template #option="{ option }">
                    <span class="flex min-w-0 items-center gap-2"><UiCountryFlag :code="countryCode(option.place)" /><span class="min-w-0 wrap-anywhere">{{ option.label }}</span></span>
                </template>
                <template #empty>
                    {{ loading ? t('jobs.search.loading') : t('home.search.noLocations') }}
                </template>
            </FormCombobox>
            <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        </FormSearchActions>
    </FormField>
</template>
