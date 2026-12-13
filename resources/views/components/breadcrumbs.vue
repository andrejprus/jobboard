<script setup>
defineProps(['items', 'label']);
</script>

<template>
  <nav v-if="count(items)" class="ui-breadcrumbs" :aria-label="label ?? t('seo.pages.breadcrumbs')">
    <ol role="list">
      <li v-for="(item, index) in items" :key="index">
        <LucideIcon v-if="index > 0" name="chevron-right" :size="16" class="ui-breadcrumb-separator rtl:rotate-180" />
        <span v-if="index === count(items) - 1" aria-current="page">{{ item.title }}</span>
        <UiContentLink v-else-if="item.url" purpose="breadcrumb" data-variant="muted" :href="item.url">
          <LucideIcon v-if="index === 0 && item.title === t('seo.pages.home_link')" name="home" :size="16" />
          {{ item.title }}
        </UiContentLink>
        <span v-else>{{ item.title }}</span>
      </li>
    </ol>
  </nav>
</template>
