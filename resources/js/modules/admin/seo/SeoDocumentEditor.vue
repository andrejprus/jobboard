<script setup>
import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import SeoEditorFields from './SeoEditorFields.vue';
import { useSeoLabels } from './useSeoLabels';
import { useEditorExit } from './useEditorExit';
import { fieldIcon } from '@/components/forms/fieldIcons';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import { validationErrors } from '@/components/forms/validationErrors';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { deleteSeo, previewSeo, publishLanding, saveSeo } from './api';
import { fields, metadataText } from './fields';

const props = defineProps({
    section: { type: String, required: true },
    document: { type: Object, required: true },
});
const emit = defineEmits(['close', 'changed']);
const language = useLanguageStore();
const { text: t } = language;
const { fieldLabel, valueLabel } = useSeoLabels(props.section);
const initialLanguage = language.current;
const context = ref({ title: '', site_name: '', location: '', company: '', category: '', description: '' });
const previewBlock = useTemplateRef('previewBlock');
const current = ref(props.document);
const form = ref({});
const error = ref('');
const errors = ref({});
const preview = ref(null);
const saved = ref(false);
const pending = ref('');
const confirmation = ref('');
const controls = computed(() => fields[props.section]);
const isLanding = computed(() => props.section === 'landings');
const changed = computed(() => controls.value.some((field) => form.value[field.key] !== initialValue(field)));
const previewFields = computed(() => preview.value && [
    'site_name', 'title_suffix', ...metadataText, 'slug', 'summary', 'body', 'search_path', 'source_path', 'target_path', 'status',
].filter((key) => preview.value[key] != null && preview.value[key] !== ''));

function initialValue(field) {
    return current.value[field.key] ?? field.initial ?? (field.key === 'locale' ? initialLanguage : field.required ? field.options?.[0] ?? '' : '');
}

for (const field of controls.value) form.value[field.key] = initialValue(field);

const { discarding, requestClose, decide } = useEditorExit(changed, pending, () => emit('close'));

watch(form, () => {
    saved.value = false;
    preview.value = null;
}, { deep: true, flush: 'sync' });
watch(context, () => { preview.value = null; }, { deep: true });

function actionLabel(operation) {
    return t(`seo_admin.actions.${operation}`);
}

function payload() {
    return { ...form.value, ...(current.value.id ? { version: current.value.version } : {}) };
}

async function perform(operation, request) {
    if (pending.value) return;
    pending.value = operation;
    error.value = '';
    errors.value = {};
    try {
        await request();
    } catch (failure) {
        errors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}

function save() {
    if (current.value.id && !changed.value) return;
    saved.value = false;
    return perform('save', async () => {
        current.value = await saveSeo(props.section, payload(), current.value.id);
        for (const field of controls.value) form.value[field.key] = initialValue(field);
        saved.value = true;
        emit('changed');
    });
}

function generatePreview() {
    preview.value = null;
    return perform('preview', async () => {
        const values = props.section === 'templates' ? { ...payload(), context: context.value } : payload();
        preview.value = await previewSeo(props.section, values);
        await nextTick();
        previewBlock.value?.focus();
    });
}

function confirmAction() {
    if (!confirmation.value || pending.value) return;
    const operation = confirmation.value;
    return perform(operation, async () => {
        const { id, version } = current.value;
        if (operation === 'delete') {
            await deleteSeo(props.section, id, version);
            confirmation.value = '';
            emit('changed');
            emit('close');
            return;
        }
        current.value = await publishLanding(id, version, operation === 'publish');
        confirmation.value = '';
        saved.value = false;
        emit('changed');
    });
}
</script>

<template>
  <UiModal open scrollable editor-icon="search" size="xl" :title="t(`seo_admin.sections.${section}`)" :busy="!!pending" :close-on-backdrop="false" @close="requestClose">
    <UiForm :validation-route="current.id ? 'audience.admin.seo.update' : 'audience.admin.seo.store'" :validation-values="form" :validation-route-params="{ section }" id="seo-document-form" class="ui-editor-form" @submit="save">
      <UiAlert v-if="error" variant="danger" :message="error" announce />
      <FormErrorSummary :errors="errors" focus-on-error />
      <UiAlert v-if="saved" variant="success" :message="t('seo_admin.saved')" announce />
      <UiAlert v-if="isLanding && current.published_at && !current.approved" :message="t('seo_admin.published_version_retained')" />
      <SeoEditorFields v-model="form" v-model:context="context" :section="section" :errors="errors" :busy="!!pending" />
      <UiRegion v-if="preview" ref="previewBlock" as="section" tabindex="-1"
        class="space-y-2 rounded-lg border border-subtle bg-surface-muted p-4" aria-live="polite">
        <UiHeading as="h3">{{ t('common.ui.preview') }}</UiHeading>
        <UiDescriptionList v-if="previewFields.length" class="ui-editor-grid">
          <UiDescriptionItem v-for="key in previewFields" :key="key" class="min-w-0" :icon="fieldIcon(key)" :label="fieldLabel(key)"
            term-class="text-sm text-secondary" value-class="whitespace-pre-wrap wrap-anywhere">{{ valueLabel(key, preview[key]) }}</UiDescriptionItem>
        </UiDescriptionList>
        <UiText v-else inherit class="text-sm text-secondary">{{ t('seo_admin.preview_empty') }}</UiText>
      </UiRegion>
    </UiForm>
    <template #footer>
      <UiButton icon="delete" v-if="current.id" variant="ghost" :disabled="!!pending" aria-haspopup="dialog" @click="error = ''; confirmation = 'delete'">{{ actionLabel('delete') }}</UiButton>
      <UiButton icon="archive" v-if="isLanding && current.published_at" variant="secondary" :disabled="changed || !!pending" aria-haspopup="dialog" @click="error = ''; confirmation = 'unpublish'">
        {{ actionLabel('unpublish') }}
      </UiButton>
      <UiButton icon="send" v-if="isLanding && current.id && !current.approved" variant="secondary" :disabled="changed || !!pending"
        aria-haspopup="dialog" @click="error = ''; confirmation = 'publish'">{{ actionLabel('publish') }}</UiButton>
      <UiButton icon="view" variant="secondary" :loading="pending === 'preview'" :disabled="!!pending" @click="generatePreview">{{ t('common.ui.preview') }}</UiButton>
      <UiButton icon="close" variant="secondary" :disabled="!!pending" @click="requestClose">{{ t('common.ui.close') }}</UiButton>
      <UiButton icon="save" type="submit" form="seo-document-form" :loading="pending === 'save'" :disabled="!!pending || (!!current.id && !changed)">
        {{ t('common.ui.save-settings') }}
      </UiButton>
    </template>
  </UiModal>
  <UiConfirmDialog v-if="discarding" open :title="t('admin.translations.discard')" :description="t('admin.translations.unsaved')"
    :confirm-label="t('admin.translations.discard')" @cancel="decide(false)" @confirm="decide(true)" />
  <UiConfirmDialog v-else-if="confirmation" open :title="actionLabel(confirmation)" :description="t(`seo_admin.confirm.${confirmation}`)"
    :variant="confirmation === 'publish' ? 'primary' : 'danger'" :confirm-label="actionLabel(confirmation)"
    :loading="!!pending" :close-on-confirm="false" :error="error" :confirm-icon="confirmation === 'publish' ? 'send' : confirmation === 'delete' ? 'delete' : 'archive'"
    @cancel="confirmation = ''" @confirm="confirmAction" />
</template>
