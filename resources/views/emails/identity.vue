<script setup>
defineProps(['mailTranslator', 'introLines', 'outroLines', 'actionText', 'actionUrl', 'displayableActionUrl']);
</script>

<template>
  <MailMessage
    :title="mailT(mailTranslator, 'notifications.account.greeting')"
    :sign-off="mailT(mailTranslator, 'notifications.account.sign_off')"
    :copyright="mailT(mailTranslator, 'runtime.mail.copyright', { year: currentYear(), application: appName() })"
    :help="mailT(mailTranslator, 'notifications.account.link_help', { action: actionText })"
    :action-url="actionUrl" :displayable-action-url="displayableActionUrl">
    <template v-for="(line, index) in introLines" :key="index">
      <template v-if="mailText()">{{ line }}{{ '\n' }}</template>
      <p v-else>{{ line }}</p>
    </template>
    <MailActionLink kind="button" :url="actionUrl" :label="actionText" />
    <template v-for="(line, index) in outroLines" :key="index">
      <template v-if="mailText()">{{ line }}{{ '\n' }}</template>
      <p v-else>{{ line }}</p>
    </template>
  </MailMessage>
</template>
