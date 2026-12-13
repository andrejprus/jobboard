<script setup lang="ts">
import { computed, useId } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import type { PartnerVacancy, UztVacancy } from '@/types/openapi.generated';

const props = defineProps<{
    item: PartnerVacancy | UztVacancy;
    pay: string;
    basis?: string;
    action: string;
}>();
const language = useLanguageStore();
const title = useId();
const place = computed(() => 'municipality' in props.item ? props.item.municipality : props.item.location);
const locale = computed(() => 'country' in props.item ? (props.item.country === 'LV' ? 'lv' : 'sv') : 'lt');
const classification = computed(() => {
    const item = props.item;
    if (!('lpk' in item && item.lpk)) return '';
    return ['LPK ' + item.lpk, item.sodra_k6 && '1-SD K6 ' + item.sodra_k6].filter(Boolean).join(' · ');
});
const deadline = computed(() => new Date(props.item.expires_on).toLocaleDateString(language.current, { timeZone: 'UTC' }));
</script>

<template>
    <article class="uzt-vacancy job-result-card" :aria-labelledby="title">
        <header class="external-job-heading">
            <UiAvatar :name="item.employer" decorative>
                <UiIcon v-if="!item.employer" name="companies" size="navigation" />
            </UiAvatar>
            <div class="min-w-0" :lang="locale">
                <UiHeading as="h3" size="md" :id="title">{{ item.title }}</UiHeading>
                <div class="external-job-details">
                    <span v-if="item.employer">{{ item.employer }}</span>
                    <span v-if="place"><UiIcon name="location" size="inline" />{{ place }}</span>
                    <span v-if="'category' in item && item.category"><UiIcon name="category" size="inline" />{{ item.category }}</span>
                </div>
            </div>
            <div v-if="pay || basis" class="external-job-rate">
                <strong v-if="pay" class="job-result-pay"><UiIcon name="salary" size="navigation" />{{ pay }}</strong>
                <span v-if="basis">{{ basis }}</span>
            </div>
        </header>
        <p v-if="'summary' in item && item.summary" :lang="locale" class="external-job-summary">{{ item.summary }}</p>
        <footer class="external-job-footer">
            <div class="external-job-details">
                <span><UiIcon name="lucide:calendar" size="inline" />{{ language.text('jobs.uzt.until') }} <time :datetime="item.expires_on">{{ deadline }}</time></span>
                <span>{{ item.number }}</span>
                <span v-if="classification">{{ classification }}</span>
            </div>
            <UiButton icon="external" :href="item.url" rel="noopener noreferrer">{{ action }}</UiButton>
        </footer>
        <p class="external-job-source"><slot /></p>
    </article>
</template>
