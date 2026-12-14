<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ changed: boolean; confirm?: boolean; busy: boolean; blocked?: boolean; saving: boolean; label?: string; notice?: string }>();
defineEmits<{ undo: [] }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion class="form-save-bar settings-actions" :class="{ 'settings-actions-idle': !changed && !notice }" data-test="settings-actions">
        <div v-if="!busy && (changed || notice)" class="settings-feedback" :class="changed ? 'text-strong' : 'text-success'"
            :role="changed ? undefined : 'status'" aria-live="polite">
            <UiIcon :name="changed ? 'edit' : 'success'" size="inline" />
            {{ changed ? t('jobs.editor.status.unsaved') : notice }}
        </div>
        <UiRegion layout="actions" class="ms-auto">
            <slot name="before" />
            <UiButton v-if="changed" icon="restore" variant="secondary" :disabled="busy" @click="$emit('undo')">
                {{ t('editor.undo') }}
            </UiButton>
            <UiButton type="submit" icon="save" :aria-haspopup="confirm ? 'dialog' : undefined" :loading="saving" :disabled="busy || blocked || !changed"
                :variant="changed ? 'primary' : 'secondary'">{{ label ?? t('common.ui.save-settings') }}</UiButton>
            <slot />
        </UiRegion>
    </UiRegion>
</template>
