<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, useId } from 'vue';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';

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
const enabled = computed(() => props.items.filter((item) => !item.disabled));
const active = computed(() => {
    const value = props.modelValue ?? selected.value;
    return enabled.value.find((item) => item.id === value)?.id ?? enabled.value[0]?.id;
});
function select(value) {
    const item = enabled.value.find(option => option.id === value);
    if (props.disabled || !item || item.id === active.value) return;
    selected.value = item.id;
    emit('update:modelValue', item.id);
    emit('change', item);
}
</script>

<template>
  <TabsRoot class="ui-tabs" :orientation="orientation" :activation-mode="activation" :model-value="active"
    :unmount-on-hide="false" @update:model-value="select">
    <TabsList class="ui-tab-list" :aria-label="label ?? t('components.tabs.label')">
      <TabsTrigger v-for="(item, index) in items" :key="item.id" as-child :value="item.id" :disabled="disabled || item.disabled">
        <UiButton unstyled type="button" class="ui-tab" :class="{ 'vertical-menu-item': orientation === 'vertical' }"
          v-bind="$slots.shared ? { id: id + '-tab-' + index, 'aria-controls': id + '-shared' } : {}"
          :disabled="disabled || item.disabled" @click="select(item.id)">
          <UiIcon :name="item.icon ?? 'document'" size="navigation" />
          <slot name="tab" :item="item">{{ item.label }}</slot>
        </UiButton>
      </TabsTrigger>
    </TabsList>
    <div class="ui-tab-panels">
      <div v-if="$slots.shared" :id="id + '-shared'" class="ui-tab-panel" role="tabpanel"
        :aria-labelledby="id + '-tab-' + items.findIndex(item => item.id === active)" tabindex="0">
        <slot name="shared" />
      </div>
      <template v-else>
        <TabsContent v-for="item in items" :key="item.id" :value="item.id" class="ui-tab-panel">
          <slot :name="item.id" :item="item"><slot name="panel" :item="item">{{ item.content }}</slot></slot>
        </TabsContent>
      </template>
    </div>
  </TabsRoot>
</template>
