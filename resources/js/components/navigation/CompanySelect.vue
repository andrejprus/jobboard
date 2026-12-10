<script setup lang="ts">
import FormSelect from '@/components/forms/FormSelect.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ companies: { id: number; name: string }[]; selected?: number }>();
const emit = defineEmits<{ select: [id: number] }>();
const { text: t } = useLanguageStore();
</script>

<template>
  <FormSelect :model-value="selected ?? ''" :aria-label="t('navigation.activeCompany')" class="max-w-full text-sm"
    @update:model-value="emit('select', Number($event))">
    <template #options>
      <option v-if="selected === undefined" value="" disabled>{{ t('navigation.activeCompany') }}</option>
      <option v-for="company in companies" :key="company.id" :value="company.id">{{ company.name }}</option>
    </template>
  </FormSelect>
</template>
