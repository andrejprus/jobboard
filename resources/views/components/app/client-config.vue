<script setup>
defineProps(['settings', 'publication', 'emailVerificationComplete', 'publicLanguages', 'hostedPreviewAccounts']);
</script>

<template>
  <meta v-if="emailVerificationComplete" name="email-verification" content="complete" />
  <component v-if="settings" is="script" id="public-settings" type="application/json">{{ json(settings) }}</component>
  <component v-if="publication" is="script" id="initial-publication" type="application/json"
    :data-path="requestPath()" :data-locale="appLocale()">{{ json(publication) }}</component>
  <component v-if="publicLanguages" is="script" id="public-languages" type="application/json">{{ json(publicLanguages) }}</component>
  <component v-if="localAccess()" is="script" id="development-sign-in" type="application/json">{{ json(developmentSignIn()) }}</component>
  <component v-else-if="hostedPreviewAccounts" is="script" id="preview-sign-in" type="application/json">{{ json(hostedPreviewAccounts) }}</component>
</template>
