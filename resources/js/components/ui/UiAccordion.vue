<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref } from 'vue';
import { AccordionContent, AccordionHeader, AccordionItem, AccordionRoot, AccordionTrigger } from 'reka-ui';

const props = defineProps({
    items: { type: Array, required: true },
    modelValue: { type: [Array, String, Number], default: undefined },
    multiple: Boolean,
    questions: Boolean,
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue', 'change']);
const selected = ref([]);
const opened = computed(() => {
    const value = props.modelValue ?? selected.value;
    return Array.isArray(value) ? value : value === null ? [] : [value];
});
// Multiple FAQ groups can share an array, including ids outside the visible group.
function key(value) {
    return typeof value + ':' + value;
}
const selection = computed(() => props.multiple ? opened.value.map(key)
    : opened.value.length ? key(opened.value[0]) : '');

function select(value) {
    const keys = new Set(Array.isArray(value) ? value : [value]);
    const item = props.items.find(option => props.multiple
        ? keys.has(key(option.id)) !== opened.value.includes(option.id)
        : value ? key(option.id) === value : opened.value.includes(option.id));
    if (props.disabled || !item) return;
    const open = keys.has(key(item.id));
    selected.value = props.multiple
        ? (open ? [...opened.value, item.id] : opened.value.filter(id => id !== item.id))
        : (open ? [item.id] : []);
    emit('update:modelValue', props.multiple ? selected.value : selected.value[0] ?? null);
    emit('change', { item, open });
}
</script>

<template>
  <AccordionRoot class="ui-accordion" :class="{ 'faq-accordion': questions }" orientation="vertical" :type="multiple ? 'multiple' : 'single'" collapsible
    :model-value="selection" :disabled="disabled" :unmount-on-hide="false" @update:model-value="select">
    <AccordionItem v-for="item in items" :key="item.id" v-slot="{ open }" as="section" class="ui-accordion-item"
      :value="key(item.id)" :disabled="item.disabled">
      <AccordionHeader>
        <AccordionTrigger as-child>
          <UiButton unstyled class="ui-accordion-trigger" type="button" :disabled="disabled || item.disabled">
            <UiIcon :name="questions ? 'lucide:chevron-down' : open ? 'collapse' : 'expand'" size="inline" />
            <slot name="title" :item="item"><span class="ui-accordion-label">{{ item.label }}</span></slot>
          </UiButton>
        </AccordionTrigger>
      </AccordionHeader>
      <AccordionContent class="ui-accordion-panel">
        <div class="ui-accordion-content">
          <slot :name="item.id" :item="item"><slot name="content" :item="item">{{ item.content }}</slot></slot>
        </div>
      </AccordionContent>
    </AccordionItem>
  </AccordionRoot>
</template>
