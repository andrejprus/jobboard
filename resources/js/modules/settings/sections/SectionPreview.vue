<script setup lang="ts">
import { ToolbarButton, ToolbarRoot } from 'reka-ui';
import { computed, nextTick } from 'vue';
import UiButton from '@/components/ui/UiButton.vue';
import SettingsSection from '@/components/layouts/SettingsSection.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';
import { buildJobSections, type JobSectionKey } from './sectionPresentation';

const props = defineProps<{ sections: JobDetailSectionLayout['sections']; saving: boolean }>();
const emit = defineEmits<{ select: [key: JobSectionKey]; restore: [] }>();
const { text: t } = useLanguageStore();
const visible = computed(() => buildJobSections(props.sections.filter(section => section.visible).map(section => section.key)));

function restore() {
    emit('restore');
    void nextTick(() => {
        const [first] = visible.value;
        if (first) emit('select', first.key);
    });
}
</script>

<template>
    <SettingsSection class="settings-preview" icon="view" :title="t('common.ui.preview')" data-test="section-preview">
        <div class="settings-totals" aria-live="polite" aria-atomic="true">
            <strong>{{ visible.length }} / {{ sections.length }}</strong>
            <span class="ms-auto">{{ t('jobForm.choice.hidden') }} · {{ sections.length - visible.length }}</span>
        </div>
        <ToolbarRoot v-if="visible.length" orientation="vertical" :aria-label="t('common.ui.preview')">
            <ol class="grid gap-1" role="list">
                <li v-for="(section, index) in visible" :key="section.key">
                    <ToolbarButton as-child :disabled="saving">
                        <UiButton :icon="section.icon" variant="ghost" :disabled="saving" @click="emit('select', section.key)">
                            <span class="min-w-0">{{ t(section.label) }}</span>
                            <template #trailing>
                                <span class="settings-preview-position" aria-hidden="true">{{ index + 1 }}</span>
                            </template>
                        </UiButton>
                    </ToolbarButton>
                </li>
            </ol>
        </ToolbarRoot>
        <UiButton v-else icon="history" variant="secondary" :disabled="saving" @click="restore">
            {{ t('platform_sections.restore') }}
        </UiButton>
    </SettingsSection>
</template>
