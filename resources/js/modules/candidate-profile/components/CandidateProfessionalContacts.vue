<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { useLanguageStore } from '@/stores/language';
import { safeWebUrl } from '@/components/forms/safeWebUrl';

defineProps({ candidate: Object });
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <UiCard variant="surface" v-if="candidate.email || Object.keys(candidate.contacts ?? {}).length" class="ui-section-flow p-5">
      <UiHeading as="h2" class="font-semibold text-strong">{{ t('candidate.ui.professional-contacts') }}</UiHeading>
      <ul class="space-y-2 wrap-anywhere text-sm text-secondary">
        <li v-if="candidate.email">{{ candidate.email }}</li>
        <template v-for="(value, key) in candidate.contacts" :key="key">
          <li v-if="value && typeof value === 'string'">
            <UiLink v-if="safeWebUrl(value)" :href="value" purpose="text" class="font-medium" rel="noopener noreferrer" target="_blank">{{ key }}</UiLink>
            <span v-else>{{ value }}</span>
          </li>
        </template>
      </ul>
    </UiCard>
</template>
