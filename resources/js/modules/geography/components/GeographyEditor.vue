<script setup>
import { useDraftGuard } from '@/composables/useDraftGuard';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import '../../../../scss/layouts/_geography-editor.scss';
import { useId } from 'vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { useFieldValidation } from '@/components/forms/validationErrors';
import UiBreadcrumbs from '@/components/navigation/UiBreadcrumbs.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { useGeographyEditor } from '../composables/useGeographyEditor';
import { useGeographyLabels } from '../labels';
import GeographyEditorFields from './GeographyEditorFields.vue';
import GeographyEditorTranslations from './GeographyEditorTranslations.vue';

const props = defineProps({
    kind: { type: String, required: true },
    record: { type: Object, default: () => ({}) },
    trail: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'saved']);
const { text } = useGeographyLabels();
const language = useLanguageStore();
const formId = useId();
const parentIds = { country_id: 'geography-editor-country', region_id: 'geography-editor-region' };
const {
    editing, route, context, form, labels, aliases, initial, values, changed, dirty,
    position, selection, chooseParents, needsRegion, crumbs, parentIssues,
    busy, errors, failed, submit,
} = useGeographyEditor(props, emit);
const validation = useFieldValidation(errors);
const { confirmation, canLeave } = useDraftGuard(() => dirty.value, () => busy.value);

async function closeEditor() {
    if (await canLeave()) emit('close');
}
</script>

<template>
    <UiDrawer open scrollable size="lg" :title="editing ? text('editTitle') : text('add', { kind: text(kind) })"
        :close-label="text('close')" :busy="busy" @close="closeEditor">
        <UiForm :id="formId" :key="context" class="geography-editor"
            :validation-route="editing ? 'audience.admin.geography.update' : 'audience.admin.geography.store'"
            :validation-route-params="{ kind: route }" :validation-values="values" :validation-issues="parentIssues" @submit="submit">
            <UiBreadcrumbs context :items="crumbs" :label="text('breadcrumb')" />
            <FormErrorSummary :errors="errors" :message="failed ? text('saveError') : undefined" :field-ids="parentIds" focus-on-error />
            <FormField v-if="chooseParents" :id="parentIds.country_id" icon="location" :label="text('location')" :loading="busy"
                :error="[...validation.messages('country_id'), ...validation.messages('region_id')]" required>
                <FormLocationSelect v-model="position" :region-id="parentIds.region_id"
                    :field-names="{ country: 'country_id', region: 'region_id' }"
                    :max-level="needsRegion ? 'region' : 'country'" required-level="region"
                    required @selection-change="selection = $event" />
            </FormField>
            <GeographyEditorFields v-model="form" :kind="kind" :editing="editing" :initial="initial" :busy="busy" :errors="errors" />
            <GeographyEditorTranslations v-model="labels" :busy="busy" :errors="errors" />
            <FormField name="alternate_names" icon="search" :label="text('aliases')" :loading="busy" :error="validation.messages('alternate_names')">
                <FormTextarea v-model="aliases" icon="search" rows="3" />
            </FormField>
            <FormField name="description" icon="document" :label="text('originalDescription')" :loading="busy" :error="errors.description">
                <FormTextarea v-model="form.description" maxlength="2000" rows="4" />
            </FormField>
        </UiForm>
        <template #footer>
            <UiButton icon="close" variant="secondary" :disabled="busy" :aria-haspopup="dirty ? 'dialog' : undefined" @click="closeEditor">{{ text('cancel') }}</UiButton>
            <UiButton icon="save" type="submit" :form="formId" :disabled="!changed" :loading="busy" :loading-label="language.text('common.saving')">
                {{ text('save') }}
            </UiButton>
        </template>
    </UiDrawer>
    <UiConfirmDialog v-bind="confirmation" />
</template>
