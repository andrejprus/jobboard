<script setup>
defineProps(['details']);
</script>

<template>
  <div class="recovery-panel">
    <span class="recovery-code">{{ details.status }}</span>
    <h1 class="recovery-title">{{ details.title }}</h1>
    <p class="recovery-message">{{ details.message }}</p>
    <div class="recovery-actions">
      <UiAction v-if="details.retry" variant="recovery" icon="refresh" class="recovery-primary" data-pwa-retry hidden>{{ t('runtime.startup.retry', {}, details.locale) }}</UiAction>
      <UiAction variant="recovery" :icon="details.signIn ? 'login' : 'briefcase'" :class="details.retry ? '' : 'recovery-primary'"
        :href="details.signIn ? route('web.workspace', { cabinet: 'login' }) : route('web.public.jobs')">
        {{ t(details.signIn ? 'runtime.error_page.sign_in' : 'runtime.error_page.jobs', {}, details.locale) }}
      </UiAction>
      <UiAction variant="recovery" icon="help-circle" :href="route('web.info', { info: 'help' })">{{ t('runtime.error_page.help', {}, details.locale) }}</UiAction>
    </div>
  </div>
</template>
