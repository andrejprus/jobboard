<script setup>
const emit = defineEmits(['submit']);
</script>

<template>
    <form @submit.prevent="emit('submit', $event)"><slot /></form>
</template>
