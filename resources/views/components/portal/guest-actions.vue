<script setup>
defineProps(['lang', 'labels', 'mobile']);
</script>

<template>
  <UiAction icon="login" :class="mobile ? null : 'guest-header-action'" :data-variant="mobile ? 'secondary' : 'ghost'"
    :href="route('web.workspace', { cabinet: 'login', ...lang })">{{ labels['navigation.login'] }}</UiAction>
  <UiAction icon="register" :class="mobile ? null : 'guest-header-action'"
    :href="route('web.workspace', { cabinet: 'register', ...lang })">{{ labels['navigation.register'] }}</UiAction>
</template>
