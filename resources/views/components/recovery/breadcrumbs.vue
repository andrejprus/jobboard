<script setup>
defineProps(['locale', 'title', 'icon']);
</script>

<template>
  <Breadcrumbs :label="t('seo.pages.breadcrumbs', {}, locale)" :items="[
    { title: t('seo.pages.home_link', {}, locale), url: route('web.public.home', { lang: locale }) },
    { title: title, icon: icon }
  ]" />
</template>
