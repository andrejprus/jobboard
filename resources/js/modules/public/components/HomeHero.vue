<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiContainer from '@/components/ui/UiContainer.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PublicHomeResponse } from '@/types/openapi.generated';
import { computed } from 'vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import HomeQuickLinks from './HomeQuickLinks.vue';
import { publicDiscoveryLinks } from '../footerLinks';

const { overview } = defineProps<{ overview: PublicHomeResponse['data'] | null; loading: boolean }>();
const language = useLanguageStore();
const { text: t } = language;
const number = (value: number) => formatNumber(value, undefined, language.current);
const platform = usePlatformUi();
const overviewStats = computed(() => ([
    { key: 'total_jobs', icon: 'jobs', label: 'home.jobsCount' },
    { key: 'total_hiring_companies', icon: 'companies', label: 'home.hiringCompaniesCount' },
] as const).filter(({ key }) => key === 'total_jobs'
    || (platform.settings.ui_home_companies && (!overview || overview.total_hiring_companies > 0))));
</script>

<template>
    <section class="home-hero" aria-labelledby="home-title">
        <UiContainer size="page" class="grid gap-4 pt-6 sm:pt-8">
            <header class="home-intro">
                <div class="grid gap-1">
                    <UiHeading id="home-title" as="h1" size="lg" class="text-balance wrap-anywhere">{{ t('home.title') }}</UiHeading>
                    <p class="text-pretty text-body text-secondary">{{ t('home.description') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <UiButton v-for="link in publicDiscoveryLinks" :key="link.to" :to="link.to" :icon="link.icon" variant="secondary">
                        {{ t(link.labelKey) }}
                    </UiButton>
                </div>
            </header>
            <slot />
            <HomeQuickLinks :counts="overview?.quick_counts" :loading="loading" />
            <ul v-if="overview || loading" role="list" class="flex flex-wrap gap-x-6 gap-y-2 text-caption text-secondary" :aria-hidden="!overview || undefined">
                <li v-for="stat in overviewStats" :key="stat.key" class="flex items-center gap-2 wrap-anywhere">
                    <UiIcon :name="stat.icon" class="shrink-0 text-muted" />
                    <span v-if="overview" class="tabular-nums">{{ t(stat.label, undefined, { value1: number(overview[stat.key]) }) }}</span>
                    <UiSkeleton v-else width="70%" />
                </li>
            </ul>
        </UiContainer>
    </section>
</template>
