<script setup lang="ts">
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed } from 'vue';
import { FormField, FormSearchInput, FormSelect } from '@/components/forms';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ error?: string | string[]; modeError?: string | string[] }>();
const query = defineModel<string>({ required: true });
const mode = defineModel<string>('mode', { required: true });
const { text: t } = useLanguageStore();
const modes = computed(() => [
    { value: 'keyword', label: t('candidate.search.modeKeyword') },
    { value: 'boolean', label: t('candidate.search.modeBoolean') },
]);
const expression = computed(() => t('candidate.search.expressionExample'));

function useExample() {
    query.value = expression.value;
    document.getElementById('keywords')?.focus();
}
</script>

<template>
  <div class="grid min-w-0 items-start gap-3 md:grid-cols-3">
    <FormField icon="settings" id="candidate-search-mode" name="search_mode" :label="t('candidate.search.modeLabel')" :error="modeError">
      <FormSelect v-model="mode" :options="modes" />
    </FormField>
    <div class="min-w-0 space-y-2 md:col-span-2">
      <FormField id="keywords" name="search"
        :label="t(mode === 'boolean' ? 'candidate.ui.keywords-boolean-search' : 'candidate.search.keywords')"
        :description="mode === 'boolean' ? t('candidate.search.booleanGuide') : undefined" :error="error">
        <FormSearchActions>
          <FormSearchInput v-model="query" :placeholder="mode === 'boolean' ? expression : undefined" :maxlength="255" />
          <template #actions><slot name="actions" /></template>
        </FormSearchActions>
      </FormField>
      <div v-if="mode === 'boolean'" class="flex flex-wrap items-center gap-2 text-sm text-secondary">
        <code class="min-w-0 wrap-anywhere">{{ expression }}</code>
        <UiButton icon="search" variant="ghost" size="sm" @click="useExample">{{ t('candidate.search.useExample') }}</UiButton>
      </div>
    </div>
  </div>
</template>
