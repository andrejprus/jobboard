<script setup>
defineProps(['settings', 'home', 'companies', 'publication', 'emailVerificationComplete', 'publicLanguages']);
</script>

<template>
  <meta v-if="emailVerificationComplete" name="email-verification" content="complete" />
  <component v-if="settings" is="script" id="public-settings" type="application/json">{{ json(settings) }}</component>
  <component v-if="companies" is="script" id="initial-companies" type="application/json">{{ json(companies) }}</component>
  <component v-if="home" is="script" id="initial-home" type="application/json"
    :data-path="requestPath()" :data-locale="appLocale()">{{ json(home) }}</component>
  <component v-if="publication" is="script" id="initial-publication" type="application/json"
    :data-path="requestPath()" :data-locale="appLocale()">{{ json(publication) }}</component>
  <component v-if="publicLanguages" is="script" id="public-languages" type="application/json">{{ json(publicLanguages) }}</component>
</template>
