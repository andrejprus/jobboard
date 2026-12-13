<script setup lang="ts">
import { useRoute } from 'vue-router';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ release: { href: string; version?: string; bytes?: string } | null }>();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const preview = [
    { icon: 'website', name: 'jobs-in-europe', label: 'jobs.europe.title' },
    { icon: 'location', name: 'job-locations', label: 'jobs.discovery.locations' },
    { icon: 'category', name: 'job-categories', label: 'jobs.discovery.categories' },
] as const;
</script>

<template>
    <header class="android-hero">
        <div class="android-copy">
            <div class="android-edition"><UiIcon name="lucide:smartphone" />{{ t('public.app.androidBadge') }}</div>
            <UiHeading as="h1" size="xl" id="mobile-app-title">{{ t('public.app.title') }}</UiHeading>
            <p class="text-lg text-secondary">{{ t('public.app.subtitle') }}</p>
            <div class="android-download">
                <UiButton v-if="release" size="lg" icon="download" :href="release.href" :download="'JobBoard-' + release.version + '.apk'">
                    {{ t('public.app.download') }}
                </UiButton>
                <span v-else role="status">{{ t('public.app.comingSoon') }}</span>
                <UiButton :to="{ name: 'jobs', query: { lang: route.query.lang } }" icon="jobs" variant="secondary" size="lg">{{ t('public.app.browseJobs') }}</UiButton>
            </div>
            <div class="android-facts">
                <span><UiIcon name="lucide:circle-check" size="inline" />{{ t('public.app.androidVersion') }}</span>
                <span v-if="release" dir="ltr"><UiIcon name="document" size="inline" />
                    {{ t('public.app.releaseFormat', undefined, { version: release.version ?? '', size: (Number(release.bytes) / 1048576).toLocaleString(language.current, { maximumFractionDigits: 2 }) }) }}
                </span>
            </div>
        </div>
        <div class="android-art">
            <div class="android-device">
                <div class="android-screen">
                    <div class="android-brand"><img src="/pwa/icon-192.png" width="40" height="40" alt="" />{{ t('common.brand.name') }}</div>
                    <UiButton v-for="item in preview" :key="item.name" unstyled :icon="item.icon" class="android-preview-link"
                        :to="{ name: item.name, query: { lang: route.query.lang } }">
                        <span>{{ t(item.label) }}</span>
                        <template #trailing><UiIcon name="forward" size="inline" /></template>
                    </UiButton>
                </div>
            </div>
        </div>
    </header>
</template>
