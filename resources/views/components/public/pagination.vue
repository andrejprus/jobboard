<script setup>
defineProps(['path', 'currentPage', 'lastPage', 'params']);
</script>

<template>
  <div class="ui-pagination">
    <UiAction v-if="currentPage > 1" icon="chevron-left" data-variant="secondary" rel="prev" :href="pageUrl(path, params, currentPage - 1)">
      {{ t('seo.pages.previous') }}
    </UiAction>
    <UiAction v-if="currentPage < lastPage" icon="chevron-right" data-variant="secondary" rel="next" :href="pageUrl(path, params, currentPage + 1)">
      {{ t('seo.pages.next') }}
    </UiAction>
  </div>
</template>
