<script setup lang="ts">
import { RovingFocusGroup, RovingFocusItem } from 'reka-ui';
import { nextTick, ref, useTemplateRef } from 'vue';
import { sectionIcon, sectionLabel, type JobSectionKey } from '../sections/sectionPresentation';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';

const props = defineProps<{
    sections: JobDetailSectionLayout['sections'];
    saving: boolean;
    errors: Record<string, string[]>;
}>();
const emit = defineEmits<{ move: [index: number, direction: -1 | 1]; toggle: [index: number, visible: boolean] }>();
const { text: t } = useLanguageStore();
const list = useTemplateRef('list');
const moved = ref<{ key: string; position: number }>();
const label = (key: string) => t(sectionLabel(key));

function focusSection(key: JobSectionKey) {
    const row = list.value?.querySelector<HTMLElement>('[data-section-key="' + key + '"]');
    row?.querySelector<HTMLElement>('input[type="checkbox"][name]')?.focus({ preventScroll: true });
    row?.scrollIntoView?.({ block: 'center' });
}
defineExpose({ focusSection });

function moveWithFocus(index: number, direction: -1 | 1, event: MouseEvent | KeyboardEvent) {
    const destination = index + direction;
    if (props.saving || !props.sections[destination]) return;
    const { key } = props.sections[index];
    const control = event instanceof KeyboardEvent ? event.target : event.currentTarget;
    emit('move', index, direction);
    void nextTick(() => {
        if (props.sections[destination]?.key !== key || !(control instanceof HTMLElement)) return;
        moved.value = { key, position: destination + 1 };
        control.focus({ preventScroll: true });
        control.closest('li')?.scrollIntoView?.({ block: 'nearest' });
    });
}
</script>

<template>
  <div class="settings-section-announcement sr-only" role="status" aria-atomic="true">
    <template v-if="moved && sections[moved.position - 1]?.key === moved.key">
      {{ label(moved.key) }} · {{ t('admin.ui.order') }} {{ moved.position }} / {{ sections.length }}
    </template>
  </div>
  <ol ref="list" class="settings-section-list" role="list">
    <li v-for="(section, index) in sections" :key="section.key"
      class="settings-section-row" :data-section-key="section.key" :data-hidden="!section.visible"
      @keydown.alt.up.exact.prevent="moveWithFocus(index, -1, $event)"
      @keydown.alt.down.exact.prevent="moveWithFocus(index, 1, $event)">
      <span class="settings-position" aria-hidden="true">{{ index + 1 }}</span>
      <FormField class="min-w-0" :name="`sections.${index}.visible`" :disabled="saving"
        :error="errors[`sections.${index}.visible`] ?? errors[`sections.${index}.key`] ?? errors[`sections.${index}`]">
        <FormCheckbox :icon="sectionIcon(section.key)" :model-value="section.visible" :label="label(section.key)"
          @update:model-value="emit('toggle', index, $event)" />
      </FormField>
      <RovingFocusGroup class="settings-movers" role="group" :aria-label="label(section.key)">
        <RovingFocusItem as-child :focusable="!saving">
          <UiIconButton variant="ghost" :disabled="saving" :aria-disabled="saving || index === 0" aria-keyshortcuts="Alt+ArrowUp"
            :label="t('navigation.order.up', undefined, { item: label(section.key) })" @click="moveWithFocus(index, -1, $event)">
            <UiIcon name="collapse" />
          </UiIconButton>
        </RovingFocusItem>
        <RovingFocusItem as-child :focusable="!saving">
          <UiIconButton variant="ghost" :disabled="saving" :aria-disabled="saving || index === sections.length - 1" aria-keyshortcuts="Alt+ArrowDown"
            :label="t('navigation.order.down', undefined, { item: label(section.key) })" @click="moveWithFocus(index, 1, $event)">
            <UiIcon name="expand" />
          </UiIconButton>
        </RovingFocusItem>
      </RovingFocusGroup>
    </li>
  </ol>
</template>
