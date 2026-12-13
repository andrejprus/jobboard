<script setup lang="ts">
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import AndroidRelease from '../components/AndroidRelease.vue';
import AndroidFeatures from '../components/AndroidFeatures.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const { text: t } = useLanguageStore();
const metadata = document.querySelector<HTMLMetaElement>('meta[name="android-release"]');
const release = metadata && {
    href: metadata.content,
    version: metadata.dataset.version,
    bytes: metadata.dataset.bytes,
    sha256: metadata.dataset.sha256,
};
</script>

<template>
    <UiRegion as="article" class="android-page" aria-labelledby="mobile-app-title">
        <AndroidRelease :release="release" />
        <AndroidFeatures />
        <UiText inherit class="android-notice"><UiIcon name="info" />{{ t('public.app.liveUpdates') }}</UiText>
    </UiRegion>
</template>
