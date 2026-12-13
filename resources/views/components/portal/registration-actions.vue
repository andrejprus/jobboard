<script setup>
defineProps(['lang', 'candidate', 'employer']);
</script>

<template>
  <UiAction icon="briefcase" :href="route('web.workspace', { cabinet: 'register', path: 'candidate', ...lang })">{{ candidate }}</UiAction>
  <UiAction icon="building" :href="route('web.workspace', { cabinet: 'register', path: 'employer', ...lang })">{{ employer }}</UiAction>
</template>
