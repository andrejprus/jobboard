<script setup lang="ts">
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { computed } from 'vue';
import { FormField, FormSearchInput, FormSelect } from '@/components/forms';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import type { EmployerCandidateSearchCard } from '@/types/openapi.generated';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ error?: string | string[]; modeError?: string | string[]; candidates: EmployerCandidateSearchCard[] }>();
const query = defineModel<string>({ required: true });
const mode = defineModel<string>('mode', { required: true });
const { text: t } = useLanguageStore();
const modes = computed(() => [
    { value: 'keyword', label: t('candidate.search.modeKeyword') },
    { value: 'boolean', label: t('candidate.search.modeBoolean') },
]);
const expression = computed(() => t('candidate.search.expressionExample'));
const suggestions = computed(() => {
    const profession = t('candidate.search.profession');
    const headline = t('candidate.profile.headline');
    const skill = t('common.ui.skills');
    return props.candidates.flatMap(candidate => {
        const profile = Array.isArray(candidate.profile) ? {} : candidate.profile ?? {};
        const roles = [profile.specialization_label, profile.profession_label || profile.profession];
        return [
            ...roles.flatMap(value => typeof value === 'string' ? [{ value, group: profession, icon: 'jobs' }] : []),
            ...(typeof profile.headline === 'string' ? [{ value: profile.headline, group: headline, icon: 'profile' }] : []),
            ...candidate.skills.map(({ name }) => ({ value: name, group: skill, icon: 'skills' })),
        ];
    });
});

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
          <FormSearchInput v-if="mode === 'boolean'" v-model="query" :placeholder="expression" :maxlength="255" />
          <FormAutocomplete v-else v-model="query" type="search" :maxlength="255" :suggestions="suggestions" />
          <template #actions><slot name="actions" /></template>
        </FormSearchActions>
      </FormField>
      <div v-if="mode === 'boolean'" class="ui-cluster text-sm text-secondary">
        <code class="min-w-0 wrap-anywhere">{{ expression }}</code>
        <UiButton icon="search" variant="ghost" size="sm" @click="useExample">{{ t('candidate.search.useExample') }}</UiButton>
      </div>
    </div>
  </div>
</template>
