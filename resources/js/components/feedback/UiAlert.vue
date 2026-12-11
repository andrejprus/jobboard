<script setup>
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';
import UiButton from '../ui/UiButton.vue';

const icons = { info: 'info', success: 'success', warning: 'warning', danger: 'error' };

defineProps({
    variant: { type: String, default: 'info' },
    title: { type: String, default: '' },
    message: { type: String, default: '' },
    dismissible: Boolean,
    dismissLabel: String,
    announce: Boolean,
});
defineEmits(['dismiss']);
const { text: t } = useLanguageStore();
</script>

<template>
  <div class="ui-alert" :data-tone="variant" :role="announce ? (variant === 'danger' ? 'alert' : 'status') : undefined">
    <slot name="icon">
      <UiIcon :name="icons[variant] ?? 'info'" size="button" class="ui-alert-icon" />
    </slot>
    <div class="ui-alert-content">
      <p v-if="title" class="ui-alert-title">{{ title }}</p>
      <slot>{{ message }}</slot>
      <slot name="actions" />
    </div>
    <slot name="dismiss">
      <UiButton icon="close" v-if="dismissible" variant="ghost" size="sm" class="ui-alert-dismiss" @click="$emit('dismiss')">
        {{ dismissLabel ?? t('navigation.dismissNotice') }}
      </UiButton>
    </slot>
  </div>
</template>
