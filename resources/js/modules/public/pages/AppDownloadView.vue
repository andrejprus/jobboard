<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { onMounted, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { appFeatures } from '../content/appFeatures';

const { text: t } = useLanguageStore();
const apkUrl = '/downloads/jobboard-android.apk';
const apkAvailable = ref(false);

onMounted(async () => {
    try {
        const response = await fetch(apkUrl, { method: 'HEAD', credentials: 'omit', cache: 'no-store' });
        apkAvailable.value = response.ok && /(?:application\/vnd\.android\.package-archive|application\/octet-stream)/u.test(response.headers.get('Content-Type') ?? '')
            && Number(response.headers.get('Content-Length') ?? 0) > 0;
    } catch {
        apkAvailable.value = false;
    }
});
</script>

<template>
  <section class="grid gap-8 py-8 sm:gap-10 sm:py-12" aria-labelledby="mobile-app-title">
    <header class="grid items-center gap-8 rounded-xl border border-subtle bg-surface-muted p-5 sm:p-8 lg:grid-cols-[minmax(0,1.15fr)_minmax(17rem,.85fr)] lg:gap-12 lg:p-12">
      <div class="ui-section-flow min-w-0">
        <span class="inline-flex items-center gap-2 rounded-full border border-info-line bg-info-surface px-3 py-1 text-sm font-medium text-primary">
          <UiIcon name="tabler:brand-android" size="inline" /> {{ t('public.app.androidBadge') }}
        </span>
        <UiHeading as="h1" id="mobile-app-title" size="xl" class="wrap-anywhere">{{ t('public.app.title') }}</UiHeading>
        <p class="max-w-prose text-lg text-secondary wrap-anywhere">{{ t('public.app.subtitle') }}</p>
        <p class="max-w-prose text-secondary wrap-anywhere">{{ t('public.app.liveUpdates') }}</p>
        <div class="flex flex-wrap items-center gap-3">
          <UiButton v-if="apkAvailable" :href="apkUrl" icon="download" :download="'jobboard-android.apk'">
            {{ t('public.app.download') }}
          </UiButton>
          <UiButton v-else icon="time" disabled variant="secondary">{{ t('public.app.comingSoon') }}</UiButton>
          <span class="text-sm text-secondary">{{ t('public.app.androidVersion') }}</span>
        </div>
      </div>

      <div class="grid justify-items-center" aria-hidden="true">
        <div class="w-full max-w-[19rem] rounded-[2rem] border-[6px] border-strong bg-surface p-3 shadow-lg">
          <div class="mb-4 flex justify-center"><span class="h-1 w-12 rounded-full bg-border-strong"></span></div>
          <div class="grid gap-4 p-2">
            <div class="flex items-center gap-3">
              <img src="/pwa/icon-192.png" width="44" height="44" alt="" class="size-11 rounded-lg" />
              <div class="grid flex-1 gap-1"><span class="h-3 w-24 rounded bg-border-strong"></span><span class="h-2 w-32 rounded bg-surface-muted"></span></div>
            </div>
            <div class="flex items-center gap-2 rounded-lg border border-subtle p-2"><UiIcon name="search" /><span class="h-2 flex-1 rounded bg-surface-muted"></span><UiIcon name="filters" /></div>
            <div v-for="feature in appFeatures.slice(0, 3)" :key="feature.id" class="rounded-lg border border-subtle p-3">
              <div class="mb-2 flex items-center gap-2"><UiIcon :name="feature.icon" color="primary" /><span class="h-2 w-28 rounded bg-border-strong"></span></div>
              <span class="block h-2 w-4/5 rounded bg-surface-muted"></span>
              <span class="mt-2 block h-2 w-3/5 rounded bg-surface-muted"></span>
            </div>
          </div>
          <div class="mx-auto mt-2 h-1 w-10 rounded-full bg-border-strong"></div>
        </div>
      </div>
    </header>

    <section class="ui-section-flow" aria-labelledby="mobile-app-features">
      <div class="ui-section-flow">
        <UiHeading as="h2" id="mobile-app-features">{{ t('public.app.featuresTitle') }}</UiHeading>
        <p class="max-w-prose text-secondary">{{ t('public.app.featuresIntro') }}</p>
      </div>
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <UiCard v-for="feature in appFeatures" :key="feature.id" variant="surface" class="grid content-start gap-3 p-5">
          <span class="grid size-12 place-items-center rounded-lg border border-subtle bg-surface-muted text-primary"><UiIcon :name="feature.icon" size="primary" /></span>
          <UiHeading as="h3" size="sm">{{ t(feature.titleKey) }}</UiHeading>
          <p class="text-secondary wrap-anywhere">{{ t(feature.descriptionKey) }}</p>
        </UiCard>
      </div>
    </section>

    <section class="grid gap-4 rounded-xl border border-subtle p-5 sm:grid-cols-[auto_1fr] sm:items-start sm:p-7" aria-labelledby="mobile-app-refresh-title">
      <span class="grid size-12 place-items-center rounded-full bg-success-surface text-success"><UiIcon name="refresh" size="primary" /></span>
      <div class="ui-section-flow min-w-0">
        <UiHeading as="h2" id="mobile-app-refresh-title" size="sm">{{ t('public.app.refreshTitle') }}</UiHeading>
        <p class="text-secondary wrap-anywhere">{{ t('public.app.refreshText') }}</p>
        <UiButton :to="{ name: 'jobs' }" icon="jobs" variant="secondary" class="justify-self-start">{{ t('public.app.browseJobs') }}</UiButton>
      </div>
    </section>
  </section>
</template>
