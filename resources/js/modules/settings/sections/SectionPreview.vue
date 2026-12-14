<script setup lang="ts">
import { computed } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';
import { sectionIcon, sectionLabel } from './sectionPresentation';

const props = defineProps<{ sections: JobDetailSectionLayout['sections']; saving: boolean }>();
const { text: t } = useLanguageStore();
const visible = computed(() => props.sections.filter(section => section.visible));

function focusSection(key: string) {
    const row = document.querySelector<HTMLElement>('[data-section-key="' + CSS.escape(key) + '"]');
    row?.querySelector<HTMLInputElement>('input')?.focus({ preventScroll: true });
    row?.scrollIntoView({ block: 'center' });
}
</script>

<template>
    <SettingsSection class="settings-preview" :title="t('common.ui.preview')" data-test="section-preview">
        <div class="settings-totals">
            <UiIcon name="view" size="inline" decorative />
            <strong>{{ visible.length }} / {{ sections.length }}</strong>
            <span class="ms-auto">{{ t('jobForm.choice.hidden') }} · {{ sections.length - visible.length }}</span>
        </div>
        <ol v-if="visible.length" class="grid gap-1" role="list">
            <li v-for="section in visible" :key="section.key">
                <UiButton :icon="sectionIcon(section.key)" variant="ghost" size="sm" :disabled="saving"
                    @click="focusSection(section.key)">{{ t(sectionLabel(section.key)) }}</UiButton>
            </li>
        </ol>
    </SettingsSection>
</template>
