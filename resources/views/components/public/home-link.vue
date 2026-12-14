<script setup>
defineProps(['href', 'icon', 'name', 'total', 'countLabel', 'quick', 'flag']);
</script>

<template>
  <li>
    <UiAction
      :icon="icon" :href="href" data-variant="ghost" :class="quick ? 'home-quick-link' : 'home-discovery-item'"
      :data-test="quick ? 'home-quick-' + quick : null"
    >
      <img v-if="flag" class="ui-country-flag" :src="flag" alt="" width="20" height="15" />
      <span>{{ name }}</span>
      <strong aria-hidden="true">{{ localizedCount(total) }}</strong>
      <span class="sr-only">{{ interpolate(countLabel, { '{value1}': localizedCount(total) }) }}</span>
    </UiAction>
  </li>
</template>
