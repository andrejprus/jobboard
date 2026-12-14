<script setup lang="ts">
import { computed, inject, ref, shallowRef, useId, watch, type Ref } from 'vue';
import { routeLocationKey } from 'vue-router';
import { useWorkspaceData } from '@/composables/employerWorkspace';
import { searchDebounceMs } from '@/composables/searchDebounce';
import * as apiRoutes from '@/generated/apiRoutes';
import { listEmployerApplications } from '@/modules/applications/api';
import { listEmployerJobs } from '@/modules/jobs/api';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, EmployerApplication, EmployerJobManagementRow } from '@/types/openapi.generated';
import FormError from './FormError.vue';
import FormSelect from './FormSelect.vue';
import InputActionButton from './lazyInputActionButton';
import { useOptionSearch } from './useOptionSearch';

defineOptions({ inheritAttrs: false });
const props = defineProps<{ kind: 'job' | 'application'; jobId?: number }>();
const model = defineModel<number | string | null>();
const emit = defineEmits<{ 'application-job': [id?: number] }>();
type Row = Pick<EmployerJobManagementRow, 'id' | 'title'> | EmployerApplication;
type Choice = { value: number; label: string; jobId?: number };

const auth = useAuthStore();
const language = useLanguageStore();
const errorId = useId() + '-lookup-error';
const query = ref('');
const retained = shallowRef<Choice>();
const accountId = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
const route = inject(routeLocationKey, undefined);
const company = inject<Ref<{ id: number } | undefined>>('selectedEmployerCompany', ref(undefined));
const companyId = computed(() => {
    const id = route?.query.company_id;
    return typeof id === 'string' ? id : company.value?.id?.toString();
});
const companyParams = computed(() => companyId.value ? { company_id: companyId.value } : {});
const filters = computed(() => ({ ...companyParams.value, per_page: 50, ...(props.jobId ? { job_id: props.jobId } : {}) }));
const initial = useWorkspaceData(() => props.kind === 'job'
    ? apiRoutes.audienceEmployerJobsIndex() : apiRoutes.audienceEmployerApplicationsIndex(), {
    filters: () => filters.value, locale: () => language.current,
});
const scope = computed(() => [accountId.value, companyId.value, props.kind, props.jobId].join('/'));
watch(scope, () => {
    query.value = '';
    retained.value = undefined;
}, { flush: 'sync' });

function choices(records: Row[]): Choice[] {
    return records.flatMap(row => {
        if ('title' in row) return [{ value: row.id, label: row.title }];
        if (props.jobId && props.jobId !== row.job.id) return [];
        const label = props.jobId ? row.candidate.name : row.candidate.name + ' · ' + row.job.title;
        return [{ value: row.id, label, jobId: row.job.id }];
    });
}

const search = useOptionSearch<Choice>([scope, query, () => language.current], () => {
    if (!query.value) return;
    const params = { ...filters.value, search: query.value };
    const list = props.kind === 'job' ? listEmployerJobs : listEmployerApplications;
    return {
        delay: searchDebounceMs,
        async fetch(signal, page) {
            const response = await list({ signal, params: { ...params, page } });
            return { items: choices(response.data), last: response.meta.last_page };
        },
    };
});

const listed = computed(() => choices((initial.data.value as Row[] | null) ?? []));
const id = computed(() => Number(model.value) || undefined);
const known = computed(() => listed.value.find(row => row.value === id.value)
    ?? (retained.value?.value === id.value ? retained.value : undefined));
const detail = useWorkspaceData(() => {
    if (!id.value || known.value || (initial.loading.value && !initial.data.value)) return null;
    return props.kind === 'job'
        ? apiRoutes.audienceEmployerJobsShow(id.value)
        : apiRoutes.audienceEmployerApplicationsShow(id.value);
}, { locale: () => language.current, filters: () => companyParams.value });
const selected = computed(() => {
    if (known.value) return known.value;
    const record = detail.data.value as Row | null;
    return record && record.id === id.value ? choices([record])[0] : undefined;
});
watch(() => selected.value?.jobId, job => emit('application-job', job), { immediate: true });

const results = computed(() => query.value
    ? [...new Map(search.rows.value.map(row => [row.value, row])).values()] : undefined);
const options = computed(() => {
    const combined = new Map([...listed.value, ...(results.value ?? [])].map(row => [row.value, row]));
    if (id.value && !combined.has(id.value)) {
        const pending = initial.loading.value || detail.loading.value;
        combined.set(id.value, selected.value ?? {
            value: id.value, label: language.text(pending ? 'common.ui.loading' : 'common.reference.unavailable'),
        });
    }
    return [...combined.values()];
});

function choose(value: number | string | null) {
    // Closing the search discards its pages. Keep only the selected label and dependent vacancy.
    retained.value = search.rows.value.find(row => row.value === value);
    model.value = value;
}

function more() {
    if (query.value) search.loadMore();
    else void initial.loadNext();
}

function retry() {
    if (query.value) search.retry();
    else if (initial.hasNext.value) void initial.loadNext();
    else void initial.load();
}
</script>

<template>
    <FormSelect :key="scope" v-bind="$attrs" searchable remote :icon="kind === 'job' ? 'jobs' : 'candidate'"
        :model-value="id ?? model" :options="options" :results="results"
        :options-loading="query ? search.loading.value : initial.loading.value"
        :options-failed="query ? search.failed.value : Boolean(initial.error.value)"
        :has-more="query ? search.hasMore.value : initial.hasNext.value"
        :aria-busy="detail.loading.value || undefined" :aria-describedby="detail.error.value ? errorId : undefined"
        @update:model-value="choose" @search="query = Array.from($event.trim()).slice(0, 150).join('')"
        @close="query = ''" @more="more" @retry="retry">
        <template #actions="{ locked }">
            <InputActionButton v-if="detail.error.value" action="refresh" :disabled="locked" @click="detail.load()" />
        </template>
    </FormSelect>
    <FormError v-if="detail.error.value" :id="errorId" :messages="detail.error.value" />
</template>
