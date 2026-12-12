<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import type { PublicReferencePage } from '@/types/openapi.generated';
import { loadProfessionList, type ProfessionList } from '../api/discovery';
import { discoveryLink } from '../utils/discoveryRoutes';

const props = defineProps<{ list: ProfessionList; profession: number; specialization?: number }>();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const page = ref(1);
const result = shallowRef<PublicReferencePage>();
const error = ref('');
const revision = ref(0);
const loading = ref(false);
const title = computed(() => t(props.list === 'related' ? 'jobs.discovery.relatedOccupations' : 'jobs.discovery.specializations'));
const relatedSpecialization = computed(() => props.list === 'related' ? props.specialization : undefined);

watch([() => props.list, () => props.profession, relatedSpecialization, () => language.current], () => {
    page.value = 1;
    result.value = undefined;
}, { flush: 'sync' });
watch([() => props.list, () => props.profession, relatedSpecialization, () => language.current, page, revision], async ([list, profession, specialization, locale, current], _, onCleanup) => {
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    error.value = '';
    loading.value = true;
    try {
        const { data } = await loadProfessionList(list, profession, {
            signal: controller.signal,
            params: { locale, page: current, per_page: 12, specialization_id: specialization },
        });
        if (!controller.signal.aborted) result.value = data;
    } catch (reason) {
        if (!controller.signal.aborted) error.value = errorMessage(reason);
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
}, { immediate: true });

function target(id: number) {
    const lang = route.query.lang ? language.current : undefined;
    if (props.list === 'related') {
        return discoveryLink('categories', lang, { id, kind: 'professions' });
    }
    const query = route.name === 'jobs' ? route.query : { lang };
    return { name: 'jobs', query: { ...query, profession_id: props.profession, specialization_id: id, page: undefined } };
}
</script>

<template>
    <StateBlock v-if="error" state="error" :message="error" :action-label="t('jobs.search.retry')" @action="revision++" />
    <div v-else-if="result?.data.length" class="space-y-2" :aria-busy="loading || undefined">
        <UiHeading as="h4">{{ title }}</UiHeading>
        <ul class="flex flex-wrap gap-2" role="list">
            <li v-for="entry in result.data" :key="entry.id" class="min-w-0">
                <UiButton icon="jobs" variant="secondary" size="sm" :to="target(entry.id)"
                    :aria-current="specialization === entry.id ? 'true' : undefined">{{ entry.name }}</UiButton>
            </li>
        </ul>
        <UiPagination v-if="result.meta.last_page > 1" v-model:page="page" :last-page="result.meta.last_page"
            :label="title" compact :loading="loading" />
    </div>
</template>
