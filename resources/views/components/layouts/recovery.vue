<script setup>
defineProps(['locale', 'robots', 'title', 'status']);
</script>

<template>
  <html :lang="locale" :dir="direction(locale)">
    <head>
      <meta charset="UTF-8">
      <meta name="color-scheme" content="only light">
      <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
      <meta name="robots" :content="robots">
      <title>{{ title }}</title>
      <link rel="stylesheet" href="/pwa/medeo.css">
      <link rel="stylesheet" href="/pwa/recovery.css">
    </head>
    <body class="recovery-document">
      <main :id="status ? 'http-error' : null" :data-status="status" class="recovery-shell">
        <UiContentLink purpose="brand" class="recovery-brand" :href="route('web.public.home')">
          <LucideIcon name="briefcase" :size="24" />{{ appName() }}
        </UiContentLink>
        <slot />
      </main>
    </body>
  </html>
</template>
