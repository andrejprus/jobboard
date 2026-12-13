<script setup>
import { pagePath } from '../../../router/pagePath.ts';
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ score: Object, scoped: Function });
const language = useLanguageStore();
const { text: uiText } = language;
</script>

<template>
    <UiLink :to="scoped(pagePath('employer.applications.show', { id: score.application_id }))" purpose="record" class="inline-flex items-center gap-2">
      <UiAvatar v-if="score.candidate?.name" :name="score.candidate.name" :src="score.candidate.avatar_url" :size="32" decorative />
      <span class="min-w-0 wrap-anywhere">{{ score.candidate?.name ?? uiText('employer.ui.application-value1', undefined, { value1: (score.application_id) }) }}</span>
    </UiLink>
    <span class="mt-1 flex items-center gap-2 font-normal text-secondary">
      <UiAvatar v-if="score.author" :name="score.author" :src="score.author_avatar_url" :size="24" decorative />
      <span class="min-w-0 wrap-anywhere">{{ score.author ?? uiText('employer.ui.deleted-account') }}</span>
    </span>
</template>
