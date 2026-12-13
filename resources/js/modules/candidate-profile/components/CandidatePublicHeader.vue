<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed } from 'vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import ProfileCover from './ProfileCover.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useLanguageStore } from '@/stores/language';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';

const props = defineProps({ candidate: Object, isEmployer: Boolean, savingFavorite: Boolean, favoriteError: String });
defineEmits(['favorite']);
const language = useLanguageStore();
const { text: t } = language;
const profile = computed(() => props.candidate.profile ?? {});
const occupation = computed(() => {
    const data = profile.value;
    return [data.category_label, data.subcategory_label, data.profession_label, data.specialization_label].filter(Boolean).join(' · ');
});
const authoredProfession = computed(() => {
    const { headline, profession, profession_label } = profile.value;
    return profession && profession !== headline && profession !== profession_label ? profession : '';
});
const additionalOccupations = computed(() => {
    const data = profile.value;
    const labels = [data.additional_profession_labels, data.additional_professions].flat().filter(Boolean);
    return [...new Set(labels)].join(', ');
});
</script>

<template>
    <UiCard variant="surface" as="header" class="p-6">
      <ProfileCover v-if="profile.cover_url" :src="profile.cover_url" />
      <div class="flex flex-wrap items-center gap-4">
        <UiAvatar :src="profile.avatar_url ?? profile.avatar ?? candidate.avatar_url" :name="candidate.name" size="xl" decorative />
        <div class="min-w-0 flex-1">
          <p v-if="profile.headline" class="text-sm font-semibold text-info">{{ profile.headline }}</p>
          <UiHeading as="h1" class="mt-1 text-page-title text-strong">{{ candidate.name }}</UiHeading>
        </div>
        <UiButton v-if="isEmployer" variant="secondary" :loading="savingFavorite" :aria-pressed="candidate.is_favorite" @click="$emit('favorite')">
          <UiIcon name="favorites" size="button" />
          {{ t('employer.workspace.favoriteCandidate') }}
        </UiButton>
      </div>
      <p v-if="favoriteError" class="mt-2 text-sm text-danger" role="alert">{{ favoriteError }}</p>
      <p class="mt-2 text-sm text-secondary"><UiFlagLabel :code="candidate.country_code ?? profile.country" :label="[profile.city, profile.country, profile.qualification].filter(Boolean).join(' · ')" /></p>
      <p v-if="authoredProfession" class="mt-2 wrap-anywhere text-sm text-secondary">{{ authoredProfession }}</p>
      <p v-if="occupation" class="mt-2 wrap-anywhere text-sm text-secondary">{{ occupation }}</p>
      <p v-if="additionalOccupations" class="mt-1 wrap-anywhere text-sm text-secondary">{{ additionalOccupations }}</p>
      <RichTextContent v-if="profile.about_document || profile.about" :value="profile.about_document ?? profile.about" class="mt-4 text-secondary" />
      <p v-if="profile.experience_years" class="mt-4 text-sm text-secondary">{{ t('candidate.profile.experienceYears', undefined, { value1: (profile.experience_years) }) }}</p>
      <ul v-if="candidate.skills.length" class="mt-4 flex flex-wrap gap-2" :aria-label="t('common.ui.skills')">
        <li v-for="skill in candidate.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-sm text-secondary">{{ skill.name }}</li>
      </ul>
    </UiCard>
</template>
