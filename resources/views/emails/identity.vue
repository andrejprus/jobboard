<script setup>
defineProps(['activation', 'mailTranslator', 'introLines', 'outroLines', 'actionText', 'actionUrl', 'displayableActionUrl']);
</script>

<template>
  <MailMessage
    :title="activation ? mailT(mailTranslator, 'notifications.verify_email.subject') : mailT(mailTranslator, 'notifications.account.greeting')"
    :verification="activation" :category="activation?.role"
    :sign-off="mailT(mailTranslator, 'notifications.account.sign_off')"
    :copyright="mailT(mailTranslator, 'runtime.mail.copyright', { year: currentYear(), application: appName() })"
    :help="mailT(mailTranslator, 'notifications.account.link_help', { action: actionText })"
    :action-url="actionUrl" :displayable-action-url="displayableActionUrl">
    <template v-if="activation">
      <template v-if="mailText()">{{ mailT(mailTranslator, 'notifications.account.greeting') }}{{ '\n' }}</template>
      <p v-else class="mail-greeting">{{ mailT(mailTranslator, 'notifications.account.greeting') }}</p>
    </template>
    <template v-for="(line, index) in introLines" :key="index">
      <template v-if="mailText()">{{ line }}{{ '\n' }}</template>
      <p v-else :class="activation ? 'mail-instructions' : null">{{ line }}</p>
    </template>
    <MailActionLink kind="button" :icon="activation ? 'verification' : 'key'" :url="actionUrl" :label="actionText" />
    <template v-if="activation">
      <template v-if="mailText()">{{ activation.expiry }}{{ '\n' }}</template>
      <p v-else class="mail-expiry"><LucideIcon name="lucide:clock" :size="16" /> {{ activation.expiry }}</p>
    </template>
    <template v-for="(line, index) in outroLines" :key="index">
      <template v-if="mailText()">{{ line }}{{ '\n' }}</template>
      <p v-else :class="activation ? 'mail-notice' : null">{{ line }}</p>
    </template>
  </MailMessage>
</template>
