<script setup>
import { onMounted, ref } from 'vue';
import { useLanguageStore } from '@/stores/language';

const language = useLanguageStore();
const failure = ref('');
onMounted(() => language.initialize());

async function change(event) {
    failure.value = '';
    try {
        await language.change(event.target.value);
    } catch {
        failure.value = 'Could not change language.';
        event.target.value = language.current;
    }
}
</script>

<template>
  <div v-if="language.enabled" class="grid gap-1">
    <select :value="language.current" aria-label="Interface language" class="max-w-36 rounded-md border-gray-200 px-2 py-1 text-xs text-gray-800" @change="change">
      <option v-for="item in language.languages" :key="item.code" :value="item.code">{{ item.name }}</option>
    </select>
    <p v-if="failure" role="alert" class="text-xs text-red-700">{{ failure }}</p>
  </div>
</template>
