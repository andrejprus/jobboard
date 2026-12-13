<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { appFeatures } from '../content/appFeatures';

const { text: t } = useLanguageStore();
const features = [
    ...appFeatures,
    { id: 'refresh', icon: 'refresh', titleKey: 'public.app.refreshTitle', descriptionKey: 'public.app.refreshText' },
] as const;
</script>

<template>
    <section class="android-features" aria-labelledby="mobile-app-features">
        <UiRegion layout="flow">
            <UiHeading as="h2" id="mobile-app-features">{{ t('public.app.featuresTitle') }}</UiHeading>
            <p class="text-secondary">{{ t('public.app.featuresIntro') }}</p>
        </UiRegion>
        <ul role="list">
            <li v-for="feature in features" :key="feature.id">
                <span class="android-symbol"><UiIcon :name="feature.icon" size="primary" /></span>
                <UiRegion layout="flow">
                    <UiHeading as="h3" size="sm">{{ t(feature.titleKey) }}</UiHeading>
                    <p class="text-secondary">{{ t(feature.descriptionKey) }}</p>
                </UiRegion>
            </li>
        </ul>
    </section>
</template>
