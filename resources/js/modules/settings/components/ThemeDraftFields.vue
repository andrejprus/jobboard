<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import InputActionButton from '@/components/forms/InputActionButton.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import lightTheme from '../../../../../database/data/design/light-theme.json';
import type { PlatformThemeTokens, PlatformThemeTypography } from '@/types/openapi.generated';
import {
    colorGroups, defaultTypography, maximumTypeSize, minimumTypeSize, tokenLabels,
    typographyFields, typographyRoles, validColor,
} from './themeFields';

const draft = defineModel<PlatformThemeTokens>('tokens', { required: true });
const typographyDraft = defineModel<Record<keyof PlatformThemeTypography, number | null>>('typography', { required: true });
defineProps<{ errors: Record<string, string[]>; disabled: boolean }>();
const emit = defineEmits<{ clipboard: [status: { variant: 'success' | 'warning'; key: string } | undefined] }>();
const { text: t } = useLanguageStore();

function pickerValue(role: keyof PlatformThemeTokens) {
    const value = draft.value[role];
    return validColor(value) ? value.toLowerCase() : lightTheme[role].toLowerCase();
}

function pickColor(role: keyof PlatformThemeTokens, value: unknown) {
    if (typeof value === 'string' && validColor(value)) draft.value[role] = value.toUpperCase();
}

function resetColors(group: readonly (keyof PlatformThemeTokens)[]) {
    for (const role of group) draft.value[role] = lightTheme[role];
}

function resetColor(role: keyof PlatformThemeTokens, id: string) {
    resetColors([role]);
    document.getElementById(id)?.focus({ preventScroll: true });
}

function resetTypeSize(role: keyof PlatformThemeTypography, id: string) {
    typographyDraft.value[role] = defaultTypography[role];
    document.getElementById(id)?.focus({ preventScroll: true });
}

async function copyColor(role: keyof PlatformThemeTokens, id: string) {
    const color = draft.value[role];
    if (!validColor(color)) return;
    emit('clipboard', undefined);
    try {
        await navigator.clipboard.writeText(color);
        emit('clipboard', { variant: 'success', key: 'components.inputActions.copied' });
    } catch {
        emit('clipboard', { variant: 'warning', key: 'components.inputActions.copyFailed' });
        const field = document.getElementById(id);
        if (field instanceof HTMLInputElement) {
            field.focus({ preventScroll: true });
            field.select();
        }
    }
}
</script>

<template>
  <FormGroup v-for="group in colorGroups" :key="group.label" class="min-w-0 space-y-3 border-b border-subtle pb-4" icon="document" :legend="t(group.label)" legend-class="text-card-title">
    <div class="grid gap-3 sm:grid-cols-2">
      <FormField v-for="role in group.roles" :key="role" v-slot="{ id }" class="min-w-0"
        :name="'tokens.' + role" :label="t(tokenLabels[role])" :error="errors['tokens.' + role]"
        :disabled="disabled" required>
        <FormInput v-model="draft[role]" pattern="#[0-9A-Fa-f]{6}"
          spellcheck="false" autocomplete="off" :clearable="false">
          <template #actions>
            <div class="w-16 shrink-0">
              <FormInput :id="id + '-picker'" name="" type="color" :model-value="pickerValue(role)" :clearable="false"
                :aria-label="t('platform_theme.color_picker', undefined, { role: t(tokenLabels[role]) })"
                class="p-1" @update:model-value="pickColor(role, $event)" />
            </div>
            <InputActionButton action="copy" :label="t('platform_theme.copy_token', undefined, { role: t(tokenLabels[role]) })"
              :disabled="disabled || !validColor(draft[role])" :aria-controls="id" @click="copyColor(role, id)" />
            <InputActionButton v-if="draft[role] !== lightTheme[role]" action="reset"
              :label="t('platform_theme.reset_token', undefined, { role: t(tokenLabels[role]) })"
              :disabled="disabled" :aria-controls="id" @click="resetColor(role, id)" />
          </template>
        </FormInput>
      </FormField>
    </div>
    <UiButton type="button" variant="ghost" size="sm" icon="restore" :disabled="disabled" @click="resetColors(group.roles)">
      {{ t('platform_theme.reset_group', undefined, { group: t(group.label) }) }}
    </UiButton>
  </FormGroup>
  <FormGroup class="min-w-0 space-y-3" icon="document" :legend="t('platform_theme.typography.title')" legend-class="text-card-title">
    <p class="text-sm text-secondary">
      {{ t('platform_theme.typography.help', undefined, { minimum: minimumTypeSize, maximum: maximumTypeSize }) }}
    </p>
    <UiRegion layout="columns">
      <FormField icon="document" v-for="role in typographyRoles" :key="role" v-slot="{ id }" :name="'typography.' + role" :label="t(typographyFields[role].label)"
        :error="errors['typography.' + role]" :disabled="disabled" required>
        <FormInput v-model="typographyDraft[role]" type="number" :min="minimumTypeSize" :max="maximumTypeSize"
          step="1" :clearable="false">
          <template #suffix>%</template>
          <template #actions>
            <InputActionButton v-if="typographyDraft[role] !== defaultTypography[role]" action="reset"
              :label="t('platform_theme.reset_token', undefined, { role: t(typographyFields[role].label) })"
              :disabled="disabled" :aria-controls="id" @click="resetTypeSize(role, id)" />
          </template>
        </FormInput>
      </FormField>
    </UiRegion>
    <UiButton type="button" variant="ghost" size="sm" icon="restore" :disabled="disabled" @click="typographyDraft = { ...defaultTypography }">
      {{ t('platform_theme.reset_group', undefined, { group: t('platform_theme.typography.title') }) }}
    </UiButton>
  </FormGroup>
</template>
