<script setup>
import { computed, defineAsyncComponent, nextTick } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import { useLanguageStore } from '@/stores/language';
import { hideablePublicHeaderIds, hiddenPublicHeaderLinks, orderPublicNavigation, publicNavIds } from '@/modules/public/nav';

const IconPicker = defineAsyncComponent(() => import('@/components/icon-picker/IconPicker.vue'));
const order = defineModel({ type: Array, required: true });
const icons = defineModel('icons', { type: Object, default: () => ({}) });
const hidden = defineModel('hidden', { type: Array, default: () => [] });
const props = defineProps({ disabled: Boolean });
const { text: t } = useLanguageStore();
const items = computed(() => orderPublicNavigation(order.value));

async function move(index, step, event) {
    const target = index + step;
    if (props.disabled || target < 0 || target >= items.value.length) return;
    const control = event.currentTarget;
    const updated = items.value.map(({ id }) => id);
    [updated[index], updated[target]] = [updated[target], updated[index]];
    order.value = updated;
    await nextTick();
    control?.focus({ preventScroll: true });
}

function chooseIcon(id, code) {
    icons.value = Object.fromEntries(items.value.map((item) => [
        item.id, item.id === id ? code : icons.value[item.id] ?? item.icon,
    ]));
}

function showLink(id, visible) {
    hidden.value = hiddenPublicHeaderLinks(visible ? hidden.value.filter((key) => key !== id) : [...hidden.value, id]);
}
</script>

<template>
  <ol class="divide-y divide-subtle" role="list">
    <li v-for="(item, index) in items" :key="item.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
      <div class="flex min-w-0 items-center gap-2">
        <span class="wrap-anywhere">{{ t(item.labelKey) }}</span>
      </div>
      <div class="flex min-w-0 flex-wrap gap-2">
        <FormCheckbox icon="confirm" v-if="hideablePublicHeaderIds.includes(item.id)" :model-value="!hidden.includes(item.id)" :disabled="disabled"
          :label="t('navigation.order.show', undefined, { item: t(item.labelKey) })" @update:model-value="showLink(item.id, $event)" />
        <IconPicker :model-value="icons[item.id] ?? item.icon" :default-code="item.icon" :disabled="disabled" compact
          :label="`${t('icons.picker.open')} · ${t(item.labelKey)}`" @update:model-value="chooseIcon(item.id, $event)" />
        <UiIconButton variant="ghost" :aria-disabled="disabled || index === 0"
          :label="t('navigation.order.up', undefined, { item: t(item.labelKey) })" @click="move(index, -1, $event)">
          <UiIcon name="collapse" />
        </UiIconButton>
        <UiIconButton variant="ghost" :aria-disabled="disabled || index === items.length - 1"
          :label="t('navigation.order.down', undefined, { item: t(item.labelKey) })" @click="move(index, 1, $event)">
          <UiIcon name="expand" />
        </UiIconButton>
      </div>
    </li>
  </ol>
  <UiButton icon="restore" variant="secondary" :disabled="disabled" @click="order = [...publicNavIds]">{{ t('navigation.order.restore') }}</UiButton>
</template>
