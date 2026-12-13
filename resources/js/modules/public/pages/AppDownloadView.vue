<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { appFeatures } from '../content/appFeatures';

const release = document.querySelector<HTMLMetaElement>('meta[name="android-release"]');
const version = release?.dataset.version;
const language = useLanguageStore();
const { text: t } = language;
const preview = [
    { icon: 'jobs', label: 'navigation.public.jobs' },
    { icon: 'companies', label: 'navigation.public.companies' },
    { icon: 'location', label: 'jobs.discovery.locations' },
] as const;
</script>

<template>
    <article class="android-page" aria-labelledby="mobile-app-title">
        <header class="android-hero">
            <div class="android-copy">
                <span class="android-edition"><UiIcon name="lucide:smartphone" />{{ t('public.app.androidBadge') }}</span>
                <UiHeading as="h1" size="xl" id="mobile-app-title">{{ t('public.app.title') }}</UiHeading>
                <p class="text-lg text-secondary">{{ t('public.app.subtitle') }}</p>
                <div class="android-download">
                    <UiButton v-if="release" size="lg" icon="download" :href="release.content" :download="'JobBoard-' + version + '.apk'">
                        {{ t('public.app.download') }}
                    </UiButton>
                    <span v-else role="status">{{ t('public.app.comingSoon') }}</span>
                    <UiButton :to="{ name: 'jobs' }" icon="jobs" variant="secondary" size="lg">{{ t('public.app.browseJobs') }}</UiButton>
                </div>
                <div class="android-facts">
                    <span><UiIcon name="lucide:circle-check" size="inline" />{{ t('public.app.androidVersion') }}</span>
                    <span v-if="release" dir="ltr">{{ t('public.app.releaseFormat', undefined, { version: version ?? '', size: (Number(release.dataset.bytes) / 1048576).toLocaleString(language.current, { maximumFractionDigits: 2 }) }) }}</span>
                </div>
                <details v-if="release" class="android-signature">
                    <summary><UiIcon name="lucide:shield-check" size="inline" /> {{ t('public.app.digest') }} <UiIcon name="lucide:chevron-down" size="inline" /></summary>
                    <code dir="ltr">{{ release.dataset.sha256 }}</code>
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

        <section class="android-features" aria-labelledby="mobile-app-features">
            <div class="ui-section-flow">
                <UiHeading as="h2" id="mobile-app-features">{{ t('public.app.featuresTitle') }}</UiHeading>
                <p class="text-secondary">{{ t('public.app.featuresIntro') }}</p>
            </div>
            <ul role="list">
                <li v-for="feature in appFeatures" :key="feature.id">
                    <span class="android-symbol"><UiIcon :name="feature.icon" size="primary" /></span>
                    <div class="ui-section-flow">
                        <UiHeading as="h3" size="sm">{{ t(feature.titleKey) }}</UiHeading>
                        <p class="text-secondary">{{ t(feature.descriptionKey) }}</p>
                    </div>
                </li>
                <li>
                    <span class="android-symbol"><UiIcon name="refresh" size="primary" /></span>
                    <div class="ui-section-flow">
                        <UiHeading as="h3" size="sm">{{ t('public.app.refreshTitle') }}</UiHeading>
                        <p class="text-secondary">{{ t('public.app.refreshText') }}</p>
                    </div>
                </li>
            </ul>
        </section>
        <p class="android-notice"><UiIcon name="info" />{{ t('public.app.liveUpdates') }}</p>
    </article>
</template>
