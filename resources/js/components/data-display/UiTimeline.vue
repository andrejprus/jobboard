<script setup>
import '../../../scss/components/_timeline.scss';
import { useLanguageStore } from '@/stores/language';
const { text: t } = useLanguageStore();
defineProps({
    items: { type: Array, required: true },
    label: String,
    size: { type: String, default: 'md' },
});
</script>

<template>
  <ol class="ui-timeline" :data-size="size" :aria-label="label ?? t('components.timeline.label')">
    <li v-for="(item, index) in items" :key="item.id ?? index" class="ui-timeline-item" :data-tone="item.variant ?? 'info'">
      <div class="ui-timeline-marker" aria-hidden="true"><slot name="marker" :item="item" /></div>
      <div class="ui-timeline-content">
        <slot :item="item" :index="index">
          <p v-if="item.title" class="ui-timeline-title">{{ item.title }}</p>
          <time v-if="item.date || item.dateLabel" :datetime="item.date">{{ item.dateLabel ?? item.date }}</time>
          <p v-if="item.description" class="ui-timeline-description">{{ item.description }}</p>
        </slot>
      </div>
    </li>
  </ol>
</template>
