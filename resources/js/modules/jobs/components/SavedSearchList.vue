<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { savedSearchLocation } from '@/modules/jobs/utils/searchFilters';
import { useLanguageStore } from '@/stores/language';
import { button, card, day, link } from '../../../composables/candidateWorkspace';
import type { SavedJobSearch } from '@/types/openapi.generated';

defineProps<{ searches: SavedJobSearch[]; saving: boolean }>();
defineEmits<{ remove: [id: number] }>();
const { text: uiText } = useLanguageStore();
</script>

<template>
    <ul class="space-y-3">
        <li v-for="search in searches" :key="search.id" :class="card" class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <UiLink purpose="record" :to="savedSearchLocation(search)" :class="link" class="wrap-anywhere">{{ search.title }}</UiLink>
                <p class="mt-1 text-sm text-secondary">{{ [search.filters.q ?? search.filters.search, search.filters.location, ...(search.filter_labels ?? []).map(({ label }) => label), day(search.created_at)].filter(Boolean).join(' · ') }}</p>
            </div>
            <UiButton variant="secondary" type="button" :class="button" :disabled="saving" @click="$emit('remove', search.id)"><UiIcon name="delete" size="inline" /> {{ uiText('common.ui.remove') }}<span class="sr-only"> {{ search.title }}</span></UiButton>
        </li>
    </ul>
</template>
