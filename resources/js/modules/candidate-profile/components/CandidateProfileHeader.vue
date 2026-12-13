<script setup lang="ts">
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { computed } from 'vue';
import ProfileCover from './ProfileCover.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { JobSearchStatus } from '@/generated/enums';
import { searchStatusKeys } from '@/modules/candidate-preferences/schemas/workPreferences';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { useLanguageStore } from '@/stores/language';
import type { CandidatePrivateProfileResponse } from '@/types/openapi.generated';

const props = defineProps<{ data: CandidatePrivateProfileResponse['data']; avatarSrc?: string; coverRevision?: number }>();
const emit = defineEmits(['edit']);
const language = useLanguageStore();
const { text: t } = language;

const name = computed(() => [props.data.profile.first_name, props.data.profile.last_name]
    .map((part) => part?.trim()).filter(Boolean).join(' ') || props.data.name);
const location = computed(() => {
    const place = props.data.profile;
    const code = place.country_code?.toUpperCase();
    const country = code && /^[A-Z]{2}$/u.test(code) ? displayName(language.current, 'region', code) : place.country;
    return [...new Set([place.city || place.region, country].filter(Boolean))].join(', ');
});
const status = computed(() => {
    const value = Object.values(JobSearchStatus).find((status) => status === props.data.job_search_status);
    return value ? t(searchStatusKeys[value]) : t('candidate.ui.not-specified');
});
</script>

<template>
  <UiCard as="div" role="region" aria-labelledby="candidate-profile-name" variant="muted" padding="lg">
        <ProfileCover v-if="data.profile.cover_url" :src="data.profile.cover_url" :revision="coverRevision" />
    <div class="grid min-w-0 items-center gap-4 sm:layout-icon-content">
      <UiAvatar :src="avatarSrc" :name="name" size="xl" decorative />
      <div class="grid min-w-0 gap-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <UiHeading id="candidate-profile-name" as="h2" size="lg" class="wrap-anywhere">{{ name }}</UiHeading>
            <p v-if="data.profile.headline" class="mt-1 wrap-anywhere text-secondary">{{ data.profile.headline }}</p>
            <p class="mt-2 flex min-w-0 items-center gap-2 text-sm text-secondary">
              <UiCountryFlag :code="data.profile.country_code"><UiIcon name="location" /></UiCountryFlag>
              <span class="wrap-anywhere">{{ location || t('jobs.location.unspecified') }}</span>
            </p>
          </div>
          <UiButton variant="primary" @click="emit('edit')">
            <template #leading><UiIcon name="edit" size="button" /></template>
            {{ t('candidate.ui.edit-profile') }}
          </UiButton>
        </div>
        <dl class="flex flex-wrap items-center gap-x-3 gap-y-1">
          <dt class="text-sm text-secondary"><UiIcon name="search" class="me-1" decorative /> {{ t('candidate.ui.job-search-status') }}</dt>
          <dd><UiBadge :variant="data.job_search_status === JobSearchStatus.ActiveSearch ? 'success' : 'neutral'">{{ status }}</UiBadge></dd>
        </dl>
        <UiProgress class="max-w-sm" :value="data.completion.percent" :label="t('candidate.ui.profile-completeness')" show-value />
      </div>
    </div>
  </UiCard>
</template>
