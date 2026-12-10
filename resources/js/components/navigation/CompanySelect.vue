<script setup lang="ts">
import { useLanguageStore } from '@/stores/language';

defineProps<{ companies: { id: number; name: string }[]; selected?: number }>();
const emit = defineEmits<{ select: [id: number] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <select :value="selected ?? ''" :aria-label="t('navigation.activeCompany')" class="form-control max-w-full text-sm"
    @change="emit('select', Number(($event.target as HTMLSelectElement).value))">
    <option v-if="selected === undefined" value="" disabled>{{ t('navigation.activeCompany') }}</option>
    <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
  </select>
</template>
