<script setup>
defineProps(['labels', 'lang', 'historyTitle']);
</script>

<template>
  <footer class="ui-container flex flex-wrap gap-2 py-4 text-sm" data-size="page" data-padded="true">
    <UiAction icon="map-pin" data-variant="secondary" :href="route('web.public.jobs-in-europe', lang)">{{ labels['jobs.europe.title'] }}</UiAction>
    <UiAction icon="help-circle" data-variant="secondary" :href="route('web.info', { info: 'help', ...lang })">{{ labels['navigation.footer.helpCenter'] }}</UiAction>
    <UiAction icon="download" data-variant="secondary" :href="route('web.public.mobile-app', lang)">{{ labels['navigation.footer.mobile'] }}</UiAction>
    <UiAction icon="history" lang="lt" data-variant="secondary" :href="route('web.info', { info: 'changelog', ...lang })">{{ historyTitle }}</UiAction>
  </footer>
</template>
