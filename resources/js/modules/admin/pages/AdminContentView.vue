<script setup>
import { useRevisionEditor } from '../composables/useRevisionEditor';
import UiText from '@/components/ui/UiText.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import FaqLanguagePanel from '../components/FaqLanguagePanel.vue';
import ContentRevisionHistory from '../components/ContentRevisionHistory.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { starterFaqDraft } from '../faqDraft';
import { validationErrors } from '@/components/forms/validationErrors';
import { contentRevisions, listContent, saveContentDraft, transitionContent } from '@/modules/admin/api';
import { defineAsyncComponent, computed, onScopeDispose, reactive, ref, watch } from 'vue';
import AdminContentFilters from '../components/AdminContentFilters.vue';
import AdminPageHeader from '@/modules/admin/components/AdminPageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import { TranslationTransition, translationTransitions } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { faqSlug, readFaq, isFaqComplete } from '@/modules/public/content/faq';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';
import FaqQuestionsEditor from '../components/FaqQuestionsEditor.vue';

const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const props = defineProps({ faq: Boolean });
const copy = useCopy();
const editing = ref(false);
const newContent = ref(false);
const language = useLanguageStore();
const faqLocale = ref(language.current);
const auth = useAuthStore();
const busy = ref(false);
const error = ref('');
const saved = ref(false);
const fieldErrors = ref({});
const filters = ref({});
const page = ref(1);
const form = reactive({});
const revisions = ref([]);
const historyPage = ref(1);
const historyMeta = ref(null);
const current = ref(null);
const faqIndex = ref(0);
const faqMode = ref('edit');
const original = ref('');
const dirty = computed(() => editing.value && JSON.stringify(form) !== original.value);
const incomplete = computed(() => props.faq && !isFaqComplete(form.body));

const { confirmation, canLeave, restore, runConfirmed } = useRevisionEditor({
    dirty: () => dirty.value,
    busy: () => editing.value && busy.value,
    subject: () => form.title,
    error: () => error.value,
    discardHint: 'admin.catalog.discardHint',
});

async function closeEditor() {
    if (await canLeave()) editing.value = false;
}

async function restoreRevision(version) {
    if (!current.value || dirty.value || busy.value || !allowed(TranslationTransition.Restore)) return;
    const source = current.value;
    await restore(version, async () => {
        if (source !== current.value || dirty.value) throw new Error(uiText('admin.translations.unsaved'));
        await move(TranslationTransition.Restore, version);
    });
}
const preview = ref(null);
const request = new AbortController();

function allowed(operation) {
    return operation === TranslationTransition.Review || auth.can(translationTransitions[operation].permission);
}

const actions = computed(() => current.value === null ? [] : [TranslationTransition.Review, TranslationTransition.Approve, TranslationTransition.Reject, TranslationTransition.Publish]
    .filter((operation) => allowed(operation) && translationTransitions[operation].statuses.includes(current.value.status)));
const { data, meta, loading, error: resultError, load } = useAdminQuery((signal) => props.faq
    ? contentRevisions(faqSlug, faqLocale.value, { signal })
    : listContent({ params: { ...filters.value, page: page.value }, signal, cache: false }));
const faqRevision = computed(() => data.value?.[0]?.locale === faqLocale.value ? data.value[0] : null);
const structuredFaq = computed(() => props.faq && readFaq(form.body) !== null);
const columns = [
    { key: 'title', labelKey: 'common.ui.title' }, { key: 'slug', labelKey: 'admin.ui.slug' }, { key: 'locale', labelKey: 'admin.ui.locale' },
    { key: 'published_at', labelKey: 'common.ui.status' }, { key: 'edit', labelKey: 'common.ui.edit' },
];

function useRevision(row) {
    current.value = row;
    form.title = row.title;
    form.body = row.body_document ?? row.body;
    original.value = JSON.stringify(form);
}

function edit(row = {}, newTranslation = false) {
    if (busy.value) return;
    newContent.value = !row.slug;
    if (newTranslation) newContent.value = true;
    error.value = '';
    saved.value = false;
    fieldErrors.value = {};
    current.value = null;
    revisions.value = [];
    historyPage.value = 1;
    historyMeta.value = null;
    preview.value = null;
    Object.assign(form, {
        slug: row.slug ?? '', locale: row.locale ?? language.current, title: row.title ?? '',
        body: row.body_document ?? row.body ?? '',
    });
    original.value = JSON.stringify(form);
    editing.value = true;
    if (row.slug && !newTranslation) void run(async () => {
        await loadHistory();
        if (revisions.value[0]) useRevision(revisions.value[0]);
    });
}

async function editFaq(index = 0, mode = 'edit', draft = null) {
    faqIndex.value = index;
    faqMode.value = mode;
    if (busy.value || loading.value || resultError.value) return;
    if (faqRevision.value) {
        edit(faqRevision.value);
        return;
    }

    if (draft?.locale === faqLocale.value) {
        edit(draft, true);
        return;
    }
    const locale = faqLocale.value;
    let starter;
    await run(async () => {
        starter = await starterFaqDraft(locale, request.signal);
    });
    if (starter && props.faq && faqLocale.value === locale) edit(starter, true);
}

function showPage(next) {
    page.value = next;
    load();
}

async function run(action) {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    fieldErrors.value = {};
    try {
        await action();
    } catch (failure) {
        fieldErrors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

async function loadHistory(pageNumber = 1) {
    const result = await contentRevisions(form.slug, form.locale, { params: { page: pageNumber }, signal: request.signal });
    revisions.value = result.data;
    historyPage.value = pageNumber;
    historyMeta.value = result.meta;
}

function save() {
    if (incomplete.value) return;
    return run(async () => {
        const { slug, locale, title, body } = form;
        const content = typeof body === 'string' ? { body } : { body_document: body };
        const { data } = await saveContentDraft(slug, locale, { title, ...content, expected_revision: current.value?.version ?? 0 }, { signal: request.signal });
        useRevision(data);
        newContent.value = false;
        saved.value = true;
        await Promise.all([load(), loadHistory()]);
    });
}

function requestTransition(operation) {
    if (operation !== TranslationTransition.Publish) return move(operation);
    error.value = '';
    void runConfirmed(() => ({
        title: uiText('admin.content.publishTitle'),
        description: [form.title, uiText('admin.content.publishDescription')].join(' · '),
        variant: 'primary', confirmIcon: 'send', confirmLabel: uiText('admin.translations.publish'),
    }), async () => {
        if (dirty.value || !allowed(operation) || !actions.value.includes(operation)) return false;
        await move(operation);
        return error.value || true;
    });
}

function move(operation, historicalVersion) {
    if (!allowed(operation) || dirty.value) return;
    return run(async () => {
        const { data } = await transitionContent(form.slug, form.locale, operation, {
            expected_revision: current.value.version,
            ...(historicalVersion !== undefined && { restore_revision: historicalVersion }),
        }, { signal: request.signal });
        useRevision(data);
        preview.value = null;
        saved.value = true;
        await Promise.all([load(), loadHistory()]);
    });
}

watch(() => props.faq ? faqLocale.value : null, () => {
    editing.value = false;
    saved.value = false;
    error.value = '';
    filters.value = {};
    page.value = 1;
    void load();
}, { immediate: true });
onScopeDispose(() => request.abort());

const { text: uiText } = useLanguageStore();
</script>

<template>
  <UiRegion as="section" class="space-y-4">
    <AdminPageHeader :title="faq ? uiText('navigation.footer.help') : copy.pages.content.title"
      :description="faq ? uiText('admin.faq.description') : copy.pages.content.description">
      <template #actions>
        <UiButton icon="view" v-if="faq" :to="{ name: 'faq' }" variant="secondary">{{ uiText('admin.faq.open') }}</UiButton>
        <UiButton icon="add" v-else aria-haspopup="dialog" @click="edit()">{{ uiText('admin.ui.new-content') }}</UiButton>
      </template>
    </AdminPageHeader>
    <UiAlert v-if="saved" variant="success" :message="uiText('admin.content.saved')" announce />
    <FaqLanguagePanel v-if="faq" v-model="faqLocale" :revision="faqRevision" :loading="loading" :busy="busy"
      :load-error="resultError" :edit-error="!editing ? error : ''" :reload="load" :edit="editFaq" />
    <AdminContentFilters v-if="!faq" :loading="loading" :rows="resultError || !auth.can('admin.moderation') ? [] : data ?? []"
      @apply="filters = $event; showPage(1)" />
    <UiDataTable table-key="admin.content" v-if="!faq" :columns="columns" :rows="data ?? []" :loading="loading" :error="resultError" :caption="uiText('admin.ui.public-content')"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" @retry="load" @update:page="showPage">
      <template #cell-locale="{ value }"><UiFlagLabel :locale="value" :label="value" /></template>
      <template #cell-published_at="{ value }">{{ value ? uiText('common.ui.published') : uiText('offers.status.draft') }}</template>
      <template #cell-edit="{ row }"><UiButton icon="edit" variant="secondary" size="sm" aria-haspopup="dialog" @click="edit(row)">{{ uiText('common.ui.edit') }}</UiButton></template>
    </UiDataTable>
    <UiModal v-if="editing" open scrollable :editor-icon="faq ? 'help' : 'document'" :size="faq ? 'xl' : 'lg'" :close-on-backdrop="false" :busy="busy" @close="closeEditor" :close-label="uiText('common.ui.close')"
      :title="uiText(faq ? 'navigation.footer.help' : newContent ? 'admin.ui.new-content' : 'admin.ui.public-content')">
      <UiForm id="admin-content-editor" validation-route="audience.admin.content.draft" class="ui-editor-grid" @submit="save">
        <FormErrorSummary :errors="fieldErrors" :field-ids="{ body_document: 'platform-content-body' }" focus-on-error class="ui-editor-wide" />
        <FormField v-if="!faq" id="platform-content-slug" icon="link" name="slug" :label="uiText('admin.ui.slug')" :error="fieldErrors.slug" :readonly="!newContent || busy" required>
          <FormIdentifierInput v-model="form.slug" :source="form.title" :maxlength="80" pattern="[a-z0-9][a-z0-9\-]{0,79}" :data-autofocus="newContent ? '' : undefined" />
        </FormField>
        <FormField v-if="!faq" id="platform-content-locale" icon="languages" name="locale" :label="uiText('admin.ui.locale')" :error="fieldErrors.locale" :readonly="!newContent || busy" required>
          <FormInput v-model.trim="form.locale" maxlength="42" dir="ltr" spellcheck="false"><template #prefix><UiCountryFlag :locale="form.locale" /></template></FormInput>
        </FormField>
        <FormField id="platform-content-title" icon="document" name="title" class="ui-editor-wide" :label="uiText('common.ui.title')" :error="fieldErrors.title" :readonly="busy" required>
          <FormInput v-model.trim="form.title" maxlength="150" :data-autofocus="newContent && !faq ? undefined : ''" />
        </FormField>
        <UiRegion v-if="structuredFaq" id="platform-content-body" class="grid gap-2 ui-editor-wide" tabindex="-1">
          <FaqQuestionsEditor v-model="form.body" :mode="faqMode" :initial-index="faqIndex" :locale="faqLocale" :disabled="busy" />
        </UiRegion>
        <FormField v-else id="platform-content-body" icon="edit" name="body" :label="language.text('navigation.admin.content')" class="ui-editor-wide"
          :error="fieldErrors.body_document ?? fieldErrors.body" :disabled="busy" required>
          <FormRichTextEditor v-model="form.body" format="json" />
        </FormField>
        <UiText inherit v-if="current" class="ui-editor-wide text-sm text-secondary">{{ uiText(`enums.translation_status.${current.status}.label`) }}</UiText>
        <UiAlert v-if="error" variant="danger" :message="error" class="ui-editor-wide" announce />
        <UiRegion v-if="actions.length" class="ui-editor-actions ui-editor-wide">
          <UiButton icon="tasks" v-for="operation in actions" :key="operation" variant="secondary" :disabled="busy || dirty"
            :aria-haspopup="operation === TranslationTransition.Publish ? 'dialog' : undefined"
            @click="requestTransition(operation)">{{ uiText(`enums.translation_transition.${operation}.label`) }}</UiButton>
        </UiRegion>
      </UiForm>
      <ContentRevisionHistory v-if="current" :revisions="revisions" :current-version="current.version"
        :page="historyPage" :last-page="historyMeta?.last_page ?? 1" :faq="faq" :preview="preview"
        :busy="busy" :dirty="dirty" :can-restore="allowed(TranslationTransition.Restore)"
        :restore="restoreRevision"
        @preview="preview = $event" @navigate="(next) => run(() => loadHistory(next))" @translate="edit({ slug: form.slug }, true)" />
      <template #footer>
        <UiButton icon="close" variant="secondary" :disabled="busy" @click="closeEditor">{{ uiText('editor.cancel') }}</UiButton>
        <UiButton icon="save" type="submit" form="admin-content-editor" :disabled="incomplete" :loading="busy"
          :loading-label="uiText('components.loading')">{{ uiText('admin.ui.save-content') }}</UiButton>
      </template>
    </UiModal>
    <UiConfirmDialog v-bind="confirmation" />
  </UiRegion>
</template>
