<script setup lang="ts">
import FormField from '@/components/forms/FormField.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import LocationSearchField from '@/components/geography/LocationSearchField.vue';
import type { Place } from '@/modules/geography/searchPlaces';
import { useLanguageStore } from '@/stores/language';
import { useKeywordSuggestions } from '../composables/useKeywordSuggestions';
import type { SearchSelection } from '../utils/searchFilters';

const props = defineProps<{
    filters?: SearchSelection;
    keywordId?: string;
    pending?: boolean;
    errors?: string[];
    allowCustomValue?: boolean;
    current?: { key: string; label: string; country?: string };
}>();
const keyword = defineModel<string>('keyword', { required: true });
const place = defineModel<Place | null>('place', { required: true });
const emit = defineEmits<{ clear: []; locationSearch: [text: string | null]; selected: [place: Place | null] }>();
const { text: t } = useLanguageStore();
const { contextKey, loadSuggestions } = useKeywordSuggestions(() => props.filters);
</script>

<template>
    <FormSearchActions class="job-search-actions">
        <div class="job-search-fields">
            <FormField icon="search" :id="keywordId" name="q" :label="t('home.search.keyword')" :error="errors">
                <FormAutocomplete v-model="keyword" type="search" icon="search" maxlength="150" :pending="pending"
                    :load-suggestions="loadSuggestions" :context-key="contextKey"
                    :placeholder="t('home.search.keywordPrompt')" @clear="emit('clear')" />
            </FormField>
            <LocationSearchField v-model="place" :allow-custom-value="allowCustomValue" :current="current"
                @search="emit('locationSearch', $event)" @selected="emit('selected', $event)" />
        </div>
        <template #actions><slot /></template>
    </FormSearchActions>
</template>
