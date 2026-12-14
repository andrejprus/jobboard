<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import JobField from '@/components/jobs/JobField.vue';
import { FormSelect } from '@/components/forms';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import { useLanguageStore } from '@/stores/language';

type Choice = { id: number; name: string };
const props = defineProps<{
    company?: Choice | null;
    locked: boolean;
    loading: boolean;
    changeCompany: (id: number) => Promise<boolean>;
}>();
const { text: t } = useLanguageStore();
const { companies } = useCompanyMemberships();
const selected = ref<number | null>(null);
const pending = ref(false);
const authorized = computed(() => companies.value.filter(({ can_create_jobs }) => can_create_jobs));
const choices = computed(() => {
    const records = props.locked ? [] : authorized.value;
    if (props.company && !records.some(({ id }) => id === props.company?.id)) {
        return [props.company, ...records].map(({ id, name }) => ({
            value: id, label: name, disabled: !props.locked && records.length > 0 && id === props.company?.id,
        }));
    }
    return records.map(({ id, name }) => ({ value: id, label: name }));
});
watch(() => props.company?.id, (id) => { selected.value = id ?? null; }, { immediate: true });

async function select(id: unknown) {
    if (typeof id !== 'number' || pending.value || !authorized.value.some((company) => company.id === id)) return;
    pending.value = true;
    selected.value = id;
    try {
        if (!await props.changeCompany(id)) selected.value = props.company?.id ?? null;
    } finally {
        pending.value = false;
    }
}
</script>

<template>
  <JobField v-if="!loading && choices.length" name="company_id" :label="t('navigation.company')" :model-value="selected"
    searchable :control="FormSelect" :options="choices" :disabled="locked || pending || (choices.length < 2 && Boolean(company))"
    :placeholder="t('navigation.company')" :empty-value="null" required @update:model-value="select" />
</template>
