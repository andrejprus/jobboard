<script setup>
import { useRoute } from 'vue-router';

defineProps({ candidate: { type: Object, required: true } });
const route = useRoute();
</script>

<template>
  <div class="grid gap-3 px-5 py-4 sm:grid-cols-[1fr_auto]">
    <div class="min-w-0">
      <RouterLink
        v-if="route.meta.cabinet === 'employer'"
        :to="{ name: 'employer.candidate-detail', params: { id: candidate.id }, query: route.query.company_id ? { company_id: route.query.company_id } : {} }"
        class="font-semibold text-info hover:underline"
      >{{ candidate.name }}</RouterLink>
      <p v-else class="font-semibold text-strong">{{ candidate.name }}</p>
      <p v-if="candidate.profile?.headline" class="mt-1 text-sm text-secondary">{{ candidate.profile.headline }}</p>
      <p v-if="candidate.email" class="mt-1 text-sm text-secondary">{{ candidate.email }}</p>
      <p v-if="candidate.profile?.city || candidate.profile?.country" class="mt-1 text-sm text-secondary">
        {{ [candidate.profile.city, candidate.profile.country].filter(Boolean).join(', ') }}
      </p>
      <ul v-if="candidate.skills?.length" class="mt-2 flex flex-wrap gap-2" aria-label="Professional skills">
        <li v-for="skill in candidate.skills" :key="skill.id" class="rounded-md bg-surface-muted px-2 py-1 text-xs font-medium text-secondary">{{ skill.name }}</li>
      </ul>
    </div>
    <p v-if="candidate.skills_count !== undefined" class="self-start rounded-md bg-success-surface px-2 py-1 text-sm font-medium text-success">
      {{ candidate.skills_count }} Matched Skills
    </p>
  </div>
</template>
