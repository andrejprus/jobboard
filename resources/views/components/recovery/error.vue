<script setup>
defineProps(['details']);
</script>

<template>
  <RecoveryBreadcrumbs :locale="details.locale" :title="details.title" :icon="details.status === 403 ? 'lucide:shield-exclamation-point' : 'error'" />
  <section class="recovery-panel recovery-scene" aria-labelledby="recovery-title">
    <div class="recovery-copy">
      <span class="recovery-code" dir="ltr">{{ details.status }}</span>
      <h1 class="recovery-title" id="recovery-title">{{ details.title }}</h1>
      <p class="recovery-message">{{ details.message }}</p>
      <div class="recovery-actions">
        <UiAction v-if="details.retry" variant="recovery" icon="refresh" href="" class="recovery-primary">{{ t('runtime.startup.retry', {}, details.locale) }}</UiAction>
        <UiAction variant="recovery" :icon="details.signIn ? 'login' : 'briefcase'" :class="details.retry ? '' : 'recovery-primary'"
          :href="details.signIn ? route('web.workspace', { cabinet: 'login' }) : route('web.public.jobs')">
          {{ t(details.signIn ? 'runtime.error_page.sign_in' : 'runtime.error_page.jobs', {}, details.locale) }}
        </UiAction>
      </div>
      <div class="recovery-links">
        <UiAction variant="recovery" icon="home" :href="route('web.public.home')">{{ t('runtime.error_page.home', {}, details.locale) }}</UiAction>
        <UiAction variant="recovery" icon="help-circle" :href="route('web.info', { info: 'help' })">{{ t('runtime.error_page.help', {}, details.locale) }}</UiAction>
      </div>
    </div>
  </section>
</template>
