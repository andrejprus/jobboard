<script setup lang="ts">
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, reactive, ref, watch } from 'vue';
import { LocaleDirection, TranslationDomain } from '@/generated/enums';
import UiBadge from '@/components/data-display/UiBadge.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { previewMessage } from '@/localization/translationPreview';
import { useLanguageStore } from '@/stores/language';
import type { TranslationRow } from './api';
import { statusTone } from './presentation';

const props = defineProps<{ row: TranslationRow; text: string }>();
const language = useLanguageStore();
const { text: t } = language;
const contexts = [
    { value: 'text', label: 'admin.translations.previewText' },
    { value: 'button', label: 'admin.translations.previewButton' },
    { value: 'field', label: 'admin.translations.previewField' },
    { value: 'badge', label: 'admin.translations.previewBadge' },
    { value: 'dialog', label: 'admin.translations.previewDialog' },
    { value: 'navigation', label: 'admin.translations.previewNavigation' },
    { value: 'validation', label: 'admin.translations.previewValidation' },
    { value: 'card', label: 'admin.translations.previewCard' },
    { value: 'email', label: 'admin.translations.previewEmail' },
] as const;
const widths = [
    { value: 'compact', label: 'admin.translations.previewCompact' },
    { value: 'wide', label: 'admin.translations.previewWide' },
] as const;
const context = ref<(typeof contexts)[number]['value']>('text');
const width = ref<(typeof widths)[number]['value']>('wide');
const dialog = ref(false);

function showDialog(event: MouseEvent) {
    if (event.currentTarget instanceof HTMLElement) event.currentTarget.focus();
    dialog.value = true;
}
const nameValues = reactive<Record<string, string>>({});
const count = ref<number | null>(2);
const contextOptions = computed(() => contexts.map(({ value, label }) => ({ value, label: t(label) })));
const widthOptions = computed(() => widths.map(({ value, label }) => ({ value, label: t(label) })));
const direction = computed(() => {
    const registry = language.languages as { code: string; direction?: LocaleDirection }[];
    const locale = registry.find(({ code }) => code === props.row.locale);
    if (locale) return locale.direction ?? LocaleDirection.LeftToRight;
    try {
        const candidate = new Intl.Locale(props.row.locale) as Intl.Locale & { getTextInfo?: () => { direction: LocaleDirection } };
        return candidate.getTextInfo?.().direction ?? 'auto';
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        return 'auto';
    }
});
const message = computed(() => previewMessage(props.text, props.row.locale, props.row.message_format));
const names = computed(() => message.value.names);
const hasCount = computed(() => message.value.hasCount);
const display = computed(() => {
    const named = Object.fromEntries(names.value.filter((name) => nameValues[name]?.trim()).map((name) => [name, nameValues[name]]));
    return message.value.render(named, hasCount.value ? count.value : null);
});

watch(() => props.row.key, () => {
    const { domain, group } = props.row;
    context.value = domain === TranslationDomain.Enums ? 'badge'
        : domain === TranslationDomain.Validation ? 'validation'
        : domain === TranslationDomain.Emails ? 'email'
        : group === 'navigation' ? 'navigation' : 'text';
}, { immediate: true });
</script>

<template>
  <div class="space-y-4">
    <div class="grid gap-3 sm:grid-cols-2">
      <FormField icon="view" id="translation-preview-kind" :label="t('admin.translations.previewContext')">
        <FormSelect v-model="context" :options="contextOptions" />
      </FormField>
      <FormField icon="layout" id="translation-preview-width" :label="t('admin.translations.previewLayout')">
        <FormSelect v-model="width" :options="widthOptions" />
      </FormField>
    </div>
    <fieldset v-if="names.length || hasCount" class="min-w-0 space-y-2">
      <legend class="text-sm font-medium"><UiIcon name="view" class="me-1" decorative /> {{ t('admin.translations.previewParameters') }}</legend>
      <div class="grid gap-3 sm:grid-cols-2">
        <FormField icon="view" v-if="hasCount" id="translation-preview-count" :label="t('admin.translations.previewCount')">
          <FormInput v-model="count" type="number" min="0" step="any" data-test="translation-preview-count" />
        </FormField>
        <FormField icon="view" v-for="name in names.filter((name) => name !== 'count')" :id="`translation-preview-param-${name}`" :key="name"
          :label="t('admin.translations.previewParameter', undefined, { name })">
          <FormInput v-model="nameValues[name]" dir="auto" maxlength="200" :data-test="`translation-preview-${name}`" />
        </FormField>
      </div>
    </fieldset>
    <div class="w-full min-w-0 rounded-lg border border-subtle bg-surface p-4" :class="width === 'compact' ? 'max-w-xs' : 'max-w-none'"
      :lang="row.locale" :dir="direction" data-test="translation-preview-surface">
      <UiButton icon="view" v-if="context === 'button'" disabled><span class="whitespace-normal wrap-anywhere">{{ display }}</span></UiButton>
      <FormField icon="languages" v-else-if="context === 'field'" id="translation-preview-control" :label="display" readonly><FormInput /></FormField>
      <UiBadge v-else-if="context === 'badge'" :variant="statusTone(row.status)"><span class="wrap-anywhere">{{ display }}</span></UiBadge>
      <UiLink v-else-if="context === 'navigation'" purpose="text" disabled><span class="wrap-anywhere">{{ display }}</span></UiLink>
      <FormField icon="view" v-else-if="context === 'validation'" id="translation-preview-invalid" :label="t('admin.translations.previewField')" :error="display" readonly>
        <FormInput />
      </FormField>
      <UiCard v-else-if="context === 'card' || context === 'email'" padding="sm">
        <template #header><UiHeading as="h3" size="sm">{{ t(context === 'email' ? 'admin.translations.previewEmail' : 'admin.translations.previewCard') }}</UiHeading></template>
        <p class="whitespace-pre-wrap wrap-anywhere">{{ display }}</p>
      </UiCard>
      <div v-else-if="context === 'dialog'" class="space-y-3">
        <p class="whitespace-pre-wrap wrap-anywhere">{{ display }}</p>
        <UiButton icon="view" variant="secondary" @click="showDialog">{{ t('common.ui.open') }}</UiButton>
        <UiModal :open="dialog" :title="t('admin.translations.previewDialog')" :size="width === 'compact' ? 'sm' : 'md'" @close="dialog = false">
          <p :lang="row.locale" :dir="direction" class="whitespace-pre-wrap wrap-anywhere">{{ display }}</p>
        </UiModal>
      </div>
      <p v-else class="whitespace-pre-wrap wrap-anywhere">{{ display }}</p>
    </div>
  </div>
</template>
