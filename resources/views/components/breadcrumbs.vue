<script setup>
defineProps(['items', 'label']);
</script>

<template>
  <nav v-if="count(items)" class="ui-breadcrumbs" :aria-label="label ?? t('seo.pages.breadcrumbs')">
    <ol role="list">
      <li v-for="(item, index) in items" :key="index">
        <LucideIcon v-if="index > 0" name="chevron-right" :size="16" class="ui-breadcrumb-separator rtl:rotate-180" />
        <UiContentLink v-if="index < count(items) - 1 && item.url" purpose="breadcrumb" data-variant="muted" :href="item.url">
          <BreadcrumbItem :item="item" :home="index === 0" />
        </UiContentLink>
        <span v-else :lang="item.lang" :aria-current="index === count(items) - 1 ? 'page' : null">
          <BreadcrumbItem :item="item" :home="index === 0" />
        </span>
      </li>
    </ol>
  </nav>
</template>
