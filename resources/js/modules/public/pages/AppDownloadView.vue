<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import AndroidRelease from '../components/AndroidRelease.vue';
import AndroidFeatures from '../components/AndroidFeatures.vue';
import AndroidGuide from '../components/AndroidGuide.vue';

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
        <AndroidGuide :digest="release?.sha256" />
    </UiRegion>
</template>
