<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import UiFlagLabel from '../data-display/UiFlagLabel.vue';
import UiIcon from '../icons/UiIcon.vue';
import UiLink from '../ui/UiLink.vue';

type Breadcrumb = { id?: string | number; label: string; href?: string; to?: RouteLocationRaw; country?: string | null };

const { text: t } = useLanguageStore();
defineProps<{ items: Breadcrumb[]; label?: string }>();
</script>

<template>
  <nav class="ui-breadcrumbs" :aria-label="label ?? t('components.breadcrumbs.label')">
    <ol>
      <li v-for="(item, index) in items" :key="item.id ?? index">
        <UiIcon v-if="index" name="chevron-right" size="metadata" class="rtl:rotate-180" />
        <span v-if="index === items.length - 1" aria-current="page">
          <slot name="item" :item="item"><UiFlagLabel v-if="item.country" :code="item.country" :label="item.label" /><template v-else>{{ item.label }}</template></slot>
        </span>
        <UiLink purpose="text" v-else-if="item.href || item.to" :href="item.href" :to="item.to" variant="muted">
          <slot name="item" :item="item"><UiFlagLabel v-if="item.country" :code="item.country" :label="item.label" /><template v-else>{{ item.label }}</template></slot>
        </UiLink>
        <span v-else><slot name="item" :item="item"><UiFlagLabel v-if="item.country" :code="item.country" :label="item.label" /><template v-else>{{ item.label }}</template></slot></span>
      </li>
    </ol>
  </nav>
</template>
