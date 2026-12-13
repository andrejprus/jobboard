<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { EmployerCandidateSearchCard } from '@/types/openapi.generated';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { formatCurrency, formatCurrencyRange, formatDate, formatNumber } from '@/localization/format';
import { salaryPeriodKeys } from '@/modules/candidate-preferences/schemas/workPreferences';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{
    candidate: EmployerCandidateSearchCard;
    to: RouteLocationRaw;
    selected: boolean;
    previewing: boolean;
    selectionFull: boolean;
    saving?: boolean;
}>();
const emit = defineEmits<{ preview: [trigger: HTMLElement]; favorite: []; select: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const profile = computed(() => Array.isArray(props.candidate.profile) ? {} : (props.candidate.profile ?? {}));
function profileText(key: string) {
    const value = profile.value[key];
    return typeof value === 'string' ? value : '';
}
const occupation = computed(() => profileText('specialization_label') || profileText('profession_label') || profileText('profession')
    || profileText('subcategory_label') || profileText('category_label'));
const place = computed(() => [profileText('city'), profileText('country')].filter(Boolean).join(', '));
const experience = computed(() => {
    const years = profile.value.experience_years;
    return typeof years === 'number' || typeof years === 'string' ? formatNumber(years, undefined, language.current) : '';
});
const salary = computed(() => {
    const { minimum_salary: min, desired_salary: max, currency, salary_period: period } = props.candidate.preferences ?? {};
    if (min == null && max == null) return '';
    const amount = min != null && max != null && Number(min) !== Number(max)
        ? formatCurrencyRange(min, max, currency, undefined, language.current)
        : formatCurrency(min ?? max, currency, undefined, language.current);
    const periodKey = period && Object.hasOwn(salaryPeriodKeys, period) ? salaryPeriodKeys[period] : null;
    return periodKey ? `${amount} / ${t(periodKey)}` : amount;
});
const available = computed(() => formatDate(props.candidate.preferences?.available_from, { dateStyle: 'medium' }, language.current));
const matched = computed(() => new Set(props.candidate.matched_skill_ids));
const skills = computed(() => [...props.candidate.skills]
    .sort((first, second) => Number(matched.value.has(second.id)) - Number(matched.value.has(first.id))).slice(0, 6));

function showPreview(event: MouseEvent) {
    if (event.currentTarget instanceof HTMLElement) emit('preview', event.currentTarget);
}
</script>

<template>
  <article class="min-w-0 space-y-4 rounded-lg border bg-surface p-4 sm:p-5" :class="previewing ? 'border-primary ring-1 ring-primary' : 'border-subtle'">
    <div class="flex min-w-0 items-center gap-3">
      <UiAvatar :src="profileText('avatar_url') || profileText('avatar')" :name="candidate.name" size="lg" decorative />
      <div class="min-w-0 flex-1 wrap-anywhere">
        <h3 class="text-card-title font-semibold">
          <UiLink purpose="record" variant="plain" :to="to" class="text-info hover:underline"><bdi>{{ candidate.name }}</bdi></UiLink>
        </h3>
        <p v-if="profileText('headline')" class="mt-1 text-sm font-medium text-secondary">
          {{ profileText('headline') }}
        </p>
        <p v-if="occupation && occupation !== profileText('headline')" class="mt-1 text-sm text-secondary">
          {{ occupation }}
        </p>
        <p v-if="place" class="mt-1 flex items-center gap-1 text-sm text-secondary">
          <UiCountryFlag :code="candidate.country_code || profileText('country')"><UiIcon name="location" size="inline" class="shrink-0" /></UiCountryFlag>{{ place }}
        </p>
      </div>
    </div>

    <dl v-if="experience || salary || available" class="flex flex-wrap gap-x-6 gap-y-2 wrap-anywhere text-sm">
      <UiDescriptionItem v-if="experience" icon="calendar" :label="t('candidate.profile.yearsOfExperience')" term-class="text-secondary" value-class="font-semibold text-strong">
          {{ experience }}
      </UiDescriptionItem>
      <UiDescriptionItem v-if="salary" icon="salary" :label="t('candidate.ui.salary-expectations')" term-class="text-secondary" value-class="font-semibold text-strong">
          {{ salary }}
      </UiDescriptionItem>
      <UiDescriptionItem v-if="available" icon="verification" :label="t('candidate.ui.available-from')" term-class="text-secondary" value-class="font-semibold text-strong">
          {{ available }}
      </UiDescriptionItem>
    </dl>

    <p v-if="matched.size" class="text-sm text-secondary">{{ t('components.ui.value1-matched-skills', undefined, { value1: matched.size }) }}</p>
    <ul v-if="skills.length" class="flex flex-wrap gap-2" :aria-label="t('common.ui.skills')">
      <li v-for="skill in skills" :key="skill.id">
        <UiBadge :variant="matched.has(skill.id) ? 'info' : 'neutral'" class="wrap-anywhere">
          <UiIcon v-if="matched.has(skill.id)" name="confirm" size="inline" />{{ skill.name }}
        </UiBadge>
      </li>
    </ul>

    <div class="flex flex-wrap items-center gap-2 border-t border-subtle pt-3">
      <UiButton variant="secondary" :aria-pressed="previewing" @click="showPreview">
        <UiIcon name="view" size="button" />{{ t('jobs.search.preview') }}
      </UiButton>
      <UiButton v-if="candidate.search_actions" variant="ghost" :aria-pressed="candidate.search_actions.is_favorite" :loading="saving" @click="$emit('favorite')">
        <UiIcon name="favorites" size="button" />{{ t('employer.workspace.favoriteCandidate') }}
      </UiButton>
      <FormCheckbox icon="confirm" :model-value="selected" :disabled="selectionFull && !selected"
        :aria-label="t('candidate.search.selectNamed', undefined, { name: candidate.name })"
        class="min-h-11 items-center" @update:model-value="$emit('select')">{{ t('candidate.search.select') }}</FormCheckbox>
    </div>
  </article>
</template>
