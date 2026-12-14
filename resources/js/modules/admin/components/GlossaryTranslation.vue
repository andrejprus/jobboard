<script setup lang="ts">
import UiDisclosure from '@/components/ui/UiDisclosure.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { useLanguageStore } from '@/stores/language';
import type { Term } from '../api/terminology';

defineProps<{ term: Term }>();
const { text: t } = useLanguageStore();
const label = (key: string) => t(`translations.settings.terminology.${key}`);
</script>

<template>
  <UiFlagLabel :locale="term.target_locale"><bdi :lang="term.target_locale">{{ term.preferred_translation }}</bdi></UiFlagLabel>
  <span v-if="term.is_required" class="ms-2 text-sm font-medium">{{ label('required_term') }}</span>
  <UiDisclosure v-if="term.alternatives.length || term.forbidden.length || term.notes" summary-class="cursor-pointer text-sm text-secondary" :summary="label('details')">
    <p v-if="term.alternatives.length" class="wrap-anywhere" dir="auto">{{ label('alternatives_display') }} · {{ term.alternatives.join(', ') }}</p>
    <p v-if="term.forbidden.length" class="wrap-anywhere" dir="auto">{{ label('forbidden_display') }} · {{ term.forbidden.join(', ') }}</p>
    <p v-if="term.notes" class="wrap-anywhere" dir="auto">{{ term.notes }}</p>
  </UiDisclosure>
</template>
