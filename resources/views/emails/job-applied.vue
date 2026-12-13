<script setup>
defineProps(['mailStrings', 'application', 'candidateEmail', 'dashboardUrl']);
</script>

<template>
  <MailMessage :title="mailStrings.title" :copyright="mailStrings.copyright" :sign-off="mailStrings.signOff">
    <template v-if="mailText()">{{ mailStrings.greeting }}{{ '\n' }}</template>
    <p v-else>{{ mailStrings.greeting }}</p>
    <MailPosition :message="mailStrings.position" :title="application.job.title" />
    <template v-if="mailText()">
      {{ mailStrings.details }}{{ '\n' }}
      {{ mailStrings.name }} {{ application.user.name }}{{ '\n' }}
      <template v-if="candidateEmail">{{ mailStrings.email }} {{ candidateEmail }}{{ '\n' }}</template>
      {{ mailStrings.coverLetter }}{{ '\n' }}
      {{ application.cover_letter ?? mailStrings.noCoverLetter }}{{ '\n' }}
      {{ mailStrings.openInDashboard }}{{ '\n' }}
    </template>
    <template v-else>
      <p><strong>{{ mailStrings.details }}</strong></p>
      <ul>
        <li><strong>{{ mailStrings.name }}</strong> {{ application.user.name }}</li>
        <li v-if="candidateEmail"><strong>{{ mailStrings.email }}</strong> {{ candidateEmail }}</li>
      </ul>
      <p><strong>{{ mailStrings.coverLetter }}</strong></p>
      <p v-html="lines(application.cover_letter ?? mailStrings.noCoverLetter)" />
      <p>{{ mailStrings.openInDashboard }}</p>
    </template>
    <MailActionLink kind="button" :url="dashboardUrl" :label="mailStrings.action" />
  </MailMessage>
</template>
