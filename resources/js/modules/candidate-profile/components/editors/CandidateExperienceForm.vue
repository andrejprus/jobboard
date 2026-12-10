<script setup lang="ts">
import { computed } from 'vue';
import EditorFields from '@/components/candidates/EditorFields.vue';
import type { CandidatePrivateProfileResponse, WorkExperienceInput } from '@/types/openapi.generated';
import { experienceFields, legacyExperienceAchievements } from './editorFields';

const model = defineModel<WorkExperienceInput>({ required: true });
const props = defineProps<{
    errors?: Record<string, string[]>;
    skills?: CandidatePrivateProfileResponse['data']['skills'];
    busy?: boolean;
    legacyAchievements?: boolean;
}>();
const fields = computed(() => props.legacyAchievements
    ? experienceFields.map((field) => field.key === 'achievement_items' ? legacyExperienceAchievements : field)
    : experienceFields);
</script>

<template>
    <EditorFields v-model="model" :fields="fields" :errors="errors" :skills="skills" :busy="busy" />
</template>
