<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, nextTick, ref, useId, useSlots, watch } from 'vue';

const { text: t } = useLanguageStore();
const props = defineProps({
    items: { type: Array, required: true },
    modelValue: { type: [String, Number], default: undefined },
    label: String,
    orientation: { type: String, default: 'horizontal' },
    activation: { type: String, default: 'automatic' },
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue', 'change']);
const id = useId();
const selected = ref(undefined);
const focused = ref(undefined);
const enabled = computed(() => props.items.filter((item) => !item.disabled));
const active = computed(() => {
    const value = props.modelValue ?? selected.value;
    return enabled.value.find((item) => item.id === value)?.id ?? enabled.value[0]?.id;
});
const tabStop = computed(() => enabled.value.find((item) => item.id === focused.value)?.id ?? active.value);
watch(active, (value) => { focused.value = value; }, { immediate: true });

const tabId = (item) => `${id}-tab-${props.items.indexOf(item)}`;
const slots = useSlots();
const panelId = (item) => slots.shared ? id + '-shared' : `${id}-panel-${props.items.indexOf(item)}`;

function select(item) {
    if (props.disabled || item.disabled || item.id === active.value) return;
    selected.value = item.id;
    focused.value = item.id;
    emit('update:modelValue', item.id);
    emit('change', item);
}

function keydown(event, item) {
    if (props.disabled || item.disabled) return;
    const items = enabled.value;
    const index = items.indexOf(item);
    const rtl = event.currentTarget.closest('[dir]')?.getAttribute('dir') === 'rtl';
    const forward = props.orientation === 'vertical' ? 'ArrowDown' : rtl ? 'ArrowLeft' : 'ArrowRight';
    const back = props.orientation === 'vertical' ? 'ArrowUp' : rtl ? 'ArrowRight' : 'ArrowLeft';
    const target = {
        [forward]: items[(index + 1) % items.length],
        [back]: items[(index + items.length - 1) % items.length],
        Home: items[0],
        End: items.at(-1),
    }[event.key];
    if (!target) return;

    event.preventDefault();
    focused.value = target.id;
    if (props.activation !== 'manual') select(target);
    nextTick(() => document.getElementById(tabId(target))?.focus());
}
</script>

<template>
  <div class="ui-tabs" :data-orientation="orientation">
    <div class="ui-tab-list" role="tablist" :aria-label="label ?? t('components.tabs.label')" :aria-orientation="orientation">
      <UiButton unstyled v-for="item in items" :id="tabId(item)" :key="item.id" type="button" role="tab" class="ui-tab"
        :class="{ 'vertical-menu-item': orientation === 'vertical' }" :disabled="disabled || item.disabled" :aria-selected="item.id === active" :aria-controls="panelId(item)"
        :tabindex="item.id === tabStop ? 0 : -1" @keydown="keydown($event, item)" @click="select(item)">
        <UiIcon :name="item.icon ?? 'document'" size="navigation" />
        <slot name="tab" :item="item">{{ item.label }}</slot>
      </UiButton>
    </div>
    <div class="ui-tab-panels">
      <div v-if="$slots.shared" :id="id + '-shared'" class="ui-tab-panel" role="tabpanel"
        :aria-labelledby="id + '-tab-' + items.findIndex(item => item.id === active)" tabindex="0">
        <slot name="shared" />
      </div>
      <template v-else>
      <div v-for="item in items" v-show="item.id === active" :id="panelId(item)" :key="item.id" class="ui-tab-panel" role="tabpanel"
        :aria-labelledby="tabId(item)" tabindex="0">
        <slot :name="item.id" :item="item"><slot name="panel" :item="item">{{ item.content }}</slot></slot>
      </div>
      </template>
    </div>
  </div>
</template>
