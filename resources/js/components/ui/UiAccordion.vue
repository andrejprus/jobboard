<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, nextTick, ref, useId } from 'vue';

const props = defineProps({
    items: { type: Array, required: true },
    modelValue: { type: [Array, String, Number], default: undefined },
    multiple: Boolean,
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue', 'change']);
const id = useId();
const selected = ref([]);
const opened = computed(() => {
    const value = props.modelValue ?? selected.value;
    return Array.isArray(value) ? value : value === null ? [] : [value];
});
const headerId = (index) => `${id}-header-${index}`;
const contentId = (index) => `${id}-content-${index}`;

function toggle(item) {
    if (props.disabled || item.disabled) return;
    const open = opened.value.includes(item.id);
    const selection = props.multiple
        ? (open ? opened.value.filter((key) => key !== item.id) : [...opened.value, item.id])
        : (open ? [] : [item.id]);
    selected.value = selection;
    emit('update:modelValue', props.multiple ? selection : selection[0] ?? null);
    emit('change', { item, open: !open });
}

function keydown(event, index) {
    const eligible = props.items.map((item, position) => item.disabled ? null : position).filter((position) => position !== null);
    const current = eligible.indexOf(index);
    const target = {
        ArrowDown: eligible[(current + 1) % eligible.length],
        ArrowUp: eligible[(current + eligible.length - 1) % eligible.length],
        Home: eligible[0],
        End: eligible.at(-1),
    }[event.key];
    if (target === undefined) return;
    event.preventDefault();
    nextTick(() => document.getElementById(headerId(target))?.focus());
}
</script>

<template>
  <div class="ui-accordion">
    <section v-for="(item, index) in items" :key="item.id" class="ui-accordion-item">
      <h3>
        <UiButton unstyled :id="headerId(index)" class="ui-accordion-trigger" type="button" :disabled="disabled || item.disabled"
          :aria-expanded="opened.includes(item.id)" :aria-controls="contentId(index)" @click="toggle(item)" @keydown="keydown($event, index)">
          <UiIcon :name="opened.includes(item.id) ? 'collapse' : 'expand'" size="inline" /> <slot name="title" :item="item">{{ item.label }}</slot>
        </UiButton>
      </h3>
      <div v-show="opened.includes(item.id)" :id="contentId(index)" class="ui-accordion-content" role="region" :aria-labelledby="headerId(index)">
        <slot :name="item.id" :item="item"><slot name="content" :item="item">{{ item.content }}</slot></slot>
      </div>
    </section>
  </div>
</template>
