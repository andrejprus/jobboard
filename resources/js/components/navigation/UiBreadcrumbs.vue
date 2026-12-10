<script setup>
import { useLanguageStore } from '@/stores/language';
import UiLink from '../ui/UiLink.vue';
const { text: t } = useLanguageStore();
defineProps({ items: { type: Array, required: true }, label: String });
</script>

<template>
  <nav class="ui-breadcrumbs" :aria-label="label ?? t('components.breadcrumbs.label')">
    <ol>
      <li v-for="(item, index) in items" :key="item.id ?? index">
        <span v-if="index === items.length - 1" aria-current="page"><slot name="item" :item="item">{{ item.label }}</slot></span>
        <UiLink v-else-if="item.href || item.to" :href="item.href" :to="item.to" variant="muted"><slot name="item" :item="item">{{ item.label }}</slot></UiLink>
        <span v-else><slot name="item" :item="item">{{ item.label }}</slot></span>
      </li>
    </ol>
  </nav>
</template>
