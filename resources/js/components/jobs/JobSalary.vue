<script setup lang="ts">
import { computed } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import { asJobRecord, formatJobSalary } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{
    source?: unknown;
    legacy?: string | null;
    currency?: string | null;
    compact?: boolean;
    negotiable?: boolean;
}>();
const language = useLanguageStore();
const salary = computed(() => formatJobSalary(
    props.negotiable ? { ...asJobRecord(props.source), negotiable: true } : props.source,
    props.legacy,
    props.currency,
    language.current,
    language.text,
));
</script>

<template>
    <div v-if="salary" class="wrap-anywhere">
        <UiBadge v-if="compact" size="lg" variant="success" data-test="job-salary">{{ salary }}</UiBadge>
        <p v-else class="text-xl font-semibold text-strong" data-test="job-salary">{{ salary }}</p>
    </div>
</template>
