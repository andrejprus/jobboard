<script setup>
defineProps(['item', 'home']);
</script>

<template>
  <img v-if="item.flag" class="ui-country-flag" :src="item.flag" width="20" height="15" alt="" />
  <LucideIcon v-else :name="home ? 'home' : (item.icon ?? 'category')" :size="16" />
  {{ item.title }}
</template>
