<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ release: { href: string; version?: string; bytes?: string; sha256?: string } | null }>();
const language = useLanguageStore();
const { text: t } = language;
const preview = [
    { icon: 'jobs', label: 'navigation.public.jobs' },
    { icon: 'companies', label: 'navigation.public.companies' },
    { icon: 'location', label: 'jobs.discovery.locations' },
] as const;
</script>

<template>
    <header class="android-hero">
        <div class="android-copy">
            <span class="android-edition"><UiIcon name="lucide:smartphone" />{{ t('public.app.androidBadge') }}</span>
            <UiHeading as="h1" size="xl" id="mobile-app-title">{{ t('public.app.title') }}</UiHeading>
            <p class="text-lg text-secondary">{{ t('public.app.subtitle') }}</p>
            <div class="android-download">
                <UiButton v-if="release" size="lg" icon="download" :href="release.href" :download="'JobBoard-' + release.version + '.apk'">
                    {{ t('public.app.download') }}
                </UiButton>
                <span v-else role="status">{{ t('public.app.comingSoon') }}</span>
                <UiButton :to="{ name: 'jobs' }" icon="jobs" variant="secondary" size="lg">{{ t('public.app.browseJobs') }}</UiButton>
            </div>
            <div class="android-facts">
                <span><UiIcon name="lucide:circle-check" size="inline" />{{ t('public.app.androidVersion') }}</span>
                <span v-if="release" dir="ltr">{{ t('public.app.releaseFormat', undefined, { version: release.version ?? '', size: (Number(release.bytes) / 1048576).toLocaleString(language.current, { maximumFractionDigits: 2 }) }) }}</span>
            </div>
            <details v-if="release" class="android-signature">
                <summary><UiIcon name="lucide:shield-check" size="inline" /> {{ t('public.app.digest') }} <UiIcon name="lucide:chevron-down" size="inline" /></summary>
                <code dir="ltr">{{ release.sha256 }}</code>
            </details>
        </div>

        <div class="android-art" aria-hidden="true">
            <div class="android-device">
                <div class="android-screen">
                    <div class="android-brand"><img src="/pwa/icon-192.png" width="40" height="40" alt="" />{{ t('common.brand.name') }}</div>
                    <div class="android-finder"><UiIcon name="search" size="inline" />{{ t('home.search.keyword') }}</div>
                    <div v-for="item in preview" :key="item.icon" class="android-preview-link">
                        <UiIcon :name="item.icon" />
                        <span>{{ t(item.label) }}</span>
                        <UiIcon name="forward" size="inline" />
                    </div>
                </div>
            </div>
            <div class="android-orbit android-save"><UiIcon name="favorites" size="primary" /></div>
            <div class="android-orbit android-case"><UiIcon name="briefcase" size="category" /></div>
        </div>
    </header>
</template>
