<script setup lang="ts">
import FormEditable from '@/components/forms/FormEditable.vue';
import { renameSavedSearch } from '../api/candidateJobs';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { savedSearchLocation } from '@/modules/jobs/utils/searchFilters';
import { useLanguageStore } from '@/stores/language';
import { card, day, link } from '../../../composables/candidateWorkspace';
import type { SavedJobSearch } from '@/types/openapi.generated';

defineProps<{ searches: SavedJobSearch[]; saving: boolean; editing?: number }>();
defineEmits<{ remove: [id: number]; editing: [id?: number]; renamed: [id: number, title: string] }>();
const { text: uiText } = useLanguageStore();

async function rename(id: number, title: string) {
    const { data } = await renameSavedSearch(id, { title });
    return data?.id === id ? data.title : '';
}
</script>

<template>
    <ul class="space-y-3">
        <li v-for="search in searches" :key="search.id" :class="card" class="ui-split gap-3">
            <div class="min-w-0 flex-1">
                <FormEditable name="title" icon="search" :label="uiText('candidate.ui.name-this-search')" :model-value="search.title"
                    required :maxlength="100" :disabled="saving || (editing != null && editing !== search.id)"
                    validation-route="audience.candidate.saved-searches.rename" :validation-route-params="{ id: search.id }"
                    :save="(title: string) => rename(search.id, title)"
                    @editing="$emit('editing', $event ? search.id : undefined)" @saved="$emit('renamed', search.id, $event)">
                    <template #preview="{ value }">
                        <UiLink purpose="record" :to="savedSearchLocation(search)" :class="link" class="wrap-anywhere">{{ value }}</UiLink>
                    </template>
                </FormEditable>
                <p class="mt-1 text-sm text-secondary">{{ [search.filters.q ?? search.filters.search, search.filters.location, ...(search.filter_labels ?? []).map(({ label }) => label), day(search.created_at)].filter(Boolean).join(' · ') }}</p>
            </div>
            <UiButton icon="delete" type="button" aria-haspopup="dialog" :disabled="saving || editing != null" @click="$emit('remove', search.id)">{{ uiText('common.ui.remove') }}<span class="sr-only"> {{ search.title }}</span></UiButton>
        </li>
    </ul>
</template>
