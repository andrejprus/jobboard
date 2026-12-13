<script setup>
defineProps(['snapshot', 'generatedAt', 'jobs']);
</script>

<template>
  <LayoutsRecovery :locale="appLocale()" robots="noindex, nofollow"
    :title="t(snapshot ? 'pwa.snapshot_title' : 'pwa.offline_title') + ' · ' + appName()" :retry="true">
    <RecoveryOffline :title="t(snapshot ? 'pwa.snapshot_title' : 'pwa.offline_title')" :snapshot="snapshot" :generated-at="generatedAt" :jobs="jobs" />
  </LayoutsRecovery>
</template>
