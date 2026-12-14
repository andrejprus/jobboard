<script setup>
defineProps(['labels', 'contact']);
</script>

<template>
  <MailMessage :title="labels.title" :category="labels.category" :copyright="labels.copyright">
    <template v-if="mailText()">
      {{ labels.name }} {{ contact.name }}{{ '\n' }}
      {{ labels.email }} {{ contact.email }}{{ '\n' }}
      {{ contact.subject ?? labels.message }}{{ '\n' }}
      {{ contact.message }}{{ '\n' }}
    </template>
    <template v-else>
      <p><strong>{{ labels.name }}</strong> {{ contact.name }}</p>
      <p><strong>{{ labels.email }}</strong> {{ contact.email }}</p>
      <h2>{{ contact.subject ?? labels.message }}</h2>
      <p v-html="lines(contact.message)" />
    </template>
  </MailMessage>
</template>
