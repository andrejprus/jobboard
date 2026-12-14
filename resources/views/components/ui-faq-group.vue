<script setup>
defineProps(['title', 'items', 'compact']);
</script>

<template>
  <section class="faq-group ui-surface">
    <h2 class="ui-heading faq-group-title" data-size="md">
      <span class="faq-group-icon"><LucideIcon name="help-circle" :size="20" /></span>
      <span class="min-w-0 flex-1 wrap-anywhere">{{ title }}</span>
      <span class="faq-count" aria-hidden="true">{{ count(items) }}</span>
    </h2>
    <div class="faq-accordion">
      <details v-for="(row, index) in items" :key="index" class="ui-accordion-item" :open="compact ? null : true">
        <summary class="ui-accordion-trigger cursor-pointer">
          <h3 class="ui-accordion-label">{{ row.question }}</h3>
          <LucideIcon name="chevron-up" :size="16" />
        </summary>
        <p class="ui-accordion-content">{{ row.answer }}</p>
      </details>
    </div>
    <slot />
  </section>
</template>
