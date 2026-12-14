<script setup>
defineProps(['locale', 'robots', 'title', 'retry', 'status', 'message', 'signIn']);
</script>

<template>
  <LayoutsRecovery :locale="locale" :robots="robots" :title="title" :status="status">
    <RecoveryError :details="{status, locale, title, message, retry, signIn}" />
  </LayoutsRecovery>
</template>
