<script setup>
defineProps(['loading']);
</script>

<template>
  <div class="ui-container" data-size="page" data-padded="true">
    <div v-if="loading" id="app-startup-loading" class="space-y-4" data-test="startup-skeleton">
      <p class="text-sm text-secondary" role="status">{{ t('runtime.startup.loading') }}</p>
      <div class="space-y-4" aria-hidden="true">
        <span class="ui-skeleton" data-shape="heading" data-width="45%"></span>
        <div class="grid gap-4 sm:grid-cols-2">
          <div v-for="card in [1,2]" :key="card" class="ui-surface space-y-3 p-5">
            <span class="ui-skeleton" data-width="70%"></span>
            <span class="ui-skeleton" data-width="45%"></span>
          </div>
        </div>
      </div>
    </div>
    <div id="app-startup-error" role="alert" hidden>
      <p class="text-strong">{{ t('runtime.startup.failed') }}</p>
      <UiAction class="mt-3" href="" icon="refresh">{{ t('runtime.startup.retry') }}</UiAction>
    </div>
  </div>
</template>
