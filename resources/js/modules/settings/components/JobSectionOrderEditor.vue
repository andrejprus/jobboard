<script setup lang="ts">
import { nextTick } from 'vue';
import { sectionIcon, sectionLabel } from '../sections/sectionPresentation';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';
import type { JobDetailSectionLayout } from '@/types/openapi.generated';

defineProps<{
    sections: JobDetailSectionLayout['sections'];
    saving: boolean;
    errors: Record<string, string[]>;
}>();
const emit = defineEmits<{ move: [index: number, direction: -1 | 1]; toggle: [index: number, visible: boolean] }>();
const { text: t } = useLanguageStore();

const label = (key: string) => t(sectionLabel(key));

function moveWithFocus(index: number, direction: -1 | 1, event: MouseEvent) {
    const control = event.currentTarget;
    emit('move', index, direction);
    // UiButton блокирует фокус на время выполнения асинхронного обработчика.
    if (control instanceof HTMLElement) void nextTick(() => {
        control.focus({ preventScroll: true });
        control.closest('li')?.scrollIntoView?.({ block: 'nearest' });
    });
}
</script>

<template>
  <ol class="settings-section-list" role="list">
    <li v-for="(section, index) in sections" :key="section.key"
      class="settings-section-row" :data-section-key="section.key" :data-hidden="!section.visible">
      <span class="settings-position" aria-hidden="true">{{ index + 1 }}</span>
      <FormField class="min-w-0" :name="`sections.${index}.visible`" :disabled="saving"
        :error="errors[`sections.${index}.visible`] ?? errors[`sections.${index}.key`] ?? errors[`sections.${index}`]">
        <FormCheckbox :icon="sectionIcon(section.key)" :model-value="section.visible" :label="label(section.key)" @update:model-value="emit('toggle', index, $event)" />
      </FormField>
      <div class="settings-movers">
        <UiIconButton variant="ghost" :aria-disabled="saving || index === 0"
          :label="t('navigation.order.up', undefined, { item: label(section.key) })" @click="moveWithFocus(index, -1, $event)">
          <UiIcon name="collapse" />
        </UiIconButton>
        <UiIconButton variant="ghost" :aria-disabled="saving || index === sections.length - 1"
          :label="t('navigation.order.down', undefined, { item: label(section.key) })" @click="moveWithFocus(index, 1, $event)">
          <UiIcon name="expand" />
        </UiIconButton>
      </div>
    </li>
  </ol>
</template>
