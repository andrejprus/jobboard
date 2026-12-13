<script setup>
defineProps(['labels', 'matches', 'preferences']);
</script>

<template>
  <MailMessage :title="labels.subject" :copyright="t('runtime.mail.copyright', {year: currentYear(), application: appName()})">
    <template v-if="mailText()">{{ labels.body }}{{ '\n' }}</template>
    <p v-else>{{ labels.body }}</p>
    <MailActionLink kind="button" :url="matches" :label="labels.action" />
    <MailActionLink :url="preferences" :label="labels.settings" />
  </MailMessage>
</template>
