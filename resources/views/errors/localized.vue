<script setup>
defineProps(['locale', 'robots', 'title', 'retry', 'status', 'message', 'signIn']);
</script>

<template>
  <LayoutsRecovery :locale="locale" :robots="robots" :title="title" :retry="retry" :status="status">
    <RecoveryError :details="{status, locale, title, message, retry, signIn}" />
  </LayoutsRecovery>
</template>
