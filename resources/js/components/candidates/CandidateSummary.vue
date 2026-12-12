<script setup>
import UiLink from '@/components/ui/UiLink.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { useRoute } from 'vue-router';

const props = defineProps({ candidate: { type: Object, required: true } });
const route = useRoute();
const occupation = computed(() => {
    const profile = props.candidate.profile ?? {};
    return profile.specialization_label || profile.profession_label || profile.profession || profile.subcategory_label || profile.category_label;
});

const { text: uiText } = useLanguageStore();
</script>

<template>
  <div class="grid gap-3 px-5 py-4 sm:layout-content-action">
    <div class="min-w-0">
      <UiLink purpose="record" variant="plain"
        v-if="route.meta.cabinet === 'employer'"
        :to="{ name: 'employer.candidate-detail', params: { id: candidate.id }, query: route.query.company_id ? { company_id: route.query.company_id } : {} }"
        class="font-semibold text-info hover:underline"
      >{{ candidate.name }}</UiLink>
      <p v-else class="font-semibold text-strong">{{ candidate.name }}</p>
      <p v-if="candidate.profile?.headline" class="mt-1 wrap-anywhere text-sm text-secondary">{{ candidate.profile.headline }}</p>
      <p v-if="occupation && occupation !== candidate.profile?.headline" class="mt-1 wrap-anywhere text-sm text-secondary">{{ occupation }}</p>
      <p v-if="candidate.email" class="mt-1 wrap-anywhere text-caption text-secondary">{{ candidate.email }}</p>
      <p v-if="candidate.profile?.city || candidate.profile?.country" class="mt-1 text-sm text-secondary">
        <UiFlagLabel :code="candidate.country_code ?? candidate.profile.country" :label="[candidate.profile.city, candidate.profile.country].filter(Boolean).join(', ')" />
      </p>
      <ul v-if="candidate.skills?.length" class="mt-2 flex flex-wrap gap-2" :aria-label="uiText('components.ui.professional-skills')">
        <li v-for="skill in candidate.skills" :key="skill.id" class="min-w-0 wrap-anywhere rounded-md bg-surface-muted px-2 py-1 text-xs font-medium text-secondary">{{ skill.name }}</li>
      </ul>
    </div>
    <p v-if="candidate.skills_count !== undefined" class="self-start rounded-md bg-success-surface px-2 py-1 text-sm font-medium text-success">
      {{ uiText('components.ui.value1-matched-skills', undefined, { value1: (candidate.skills_count) }) }}
    </p>
  </div>
</template>
