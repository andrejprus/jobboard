<script setup>
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { localizationApi } from '@/api/localization';
import { validationErrors } from '@/components/forms/validationErrors';
import { contentRevisions, listContent, saveContentDraft, transitionContent } from '@/modules/admin/api';
import { defineAsyncComponent, computed, onScopeDispose, reactive, ref, watch } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { TranslationTransition, translationTransitions } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatDate } from '@/localization/format';
import { bundledMessages, hasBundledMessages } from '@/localization/messages';
import { faqSlug, readFaq, starterQuestions, writeFaq } from '@/modules/public/content/faq';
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
const faqLocales = computed(() => language.languages.map((item) => ({ value: item.code, label: item.native_name ?? item.name })));
const auth = useAuthStore();
const busy = ref(false);
const error = ref('');
const saved = ref(false);
const fieldErrors = ref({});
const page = ref(1);
const form = reactive({});
const revisions = ref([]);
const historyPage = ref(1);
const historyMeta = ref(null);
const current = ref(null);
const dirty = computed(() => current.value !== null && (form.title !== current.value.title || JSON.stringify(form.body) !== JSON.stringify(current.value.body_document ?? current.value.body)));
const preview = ref(null);
const confirmation = ref(false);
const request = new AbortController();

function allowed(operation) {
    return operation === TranslationTransition.Review || auth.can(translationTransitions[operation].permission);
}

const actions = computed(() => current.value === null ? [] : [TranslationTransition.Review, TranslationTransition.Approve, TranslationTransition.Reject, TranslationTransition.Publish]
    .filter((operation) => allowed(operation) && translationTransitions[operation].statuses.includes(current.value.status)));
const { data, meta, loading, error: resultError, load } = useAdminQuery((signal) => props.faq
    ? contentRevisions(faqSlug, faqLocale.value, { signal })
    : listContent({ params: { page: page.value }, signal }));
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
    editing.value = true;
    if (row.slug && !newTranslation) void run(async () => {
        await loadHistory();
        if (revisions.value[0]) useRevision(revisions.value[0]);
    });
}

async function editFaq() {
    if (busy.value || loading.value || resultError.value) return;
    if (faqRevision.value) {
        edit(faqRevision.value);
        return;
    }

    const locale = faqLocale.value;
    let starter;
    await run(async () => {
        let title = '';
        let rows = [{ question: '', answer: '' }];
        if (hasBundledMessages(locale)) {
            const groups = ['home', 'faq'];
            const [{ entries }, response] = await Promise.all([
                bundledMessages(locale, groups),
                localizationApi.translations(locale, groups, request.signal, true),
            ]);
            const text = (key) => response.data.data.entries[key] ?? entries[key];
            title = text('home.faq.title');
            rows = starterQuestions(text);
        }
        starter = { slug: faqSlug, locale, title, body_document: writeFaq(rows) };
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

function move(operation, historicalVersion) {
    confirmation.value = false;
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
    page.value = 1;
    void load();
}, { immediate: true });
onScopeDispose(() => request.abort());

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="space-y-4">
    <PageHeader :title="faq ? uiText('navigation.footer.help') : copy.pages.content.title"
      :description="faq ? uiText('admin.faq.description') : copy.pages.content.description">
      <template #actions>
        <UiButton icon="view" v-if="faq" :to="{ name: 'faq' }" variant="secondary">{{ uiText('admin.faq.open') }}</UiButton>
        <UiButton icon="add" v-else @click="edit()">{{ uiText('admin.ui.new-content') }}</UiButton>
      </template>
    </PageHeader>
    <UiAlert v-if="saved" variant="success" :message="uiText('admin.content.saved')" announce />
    <UiCard variant="surface" v-if="faq" class="grid gap-4 p-4 sm:p-5">
      <FormField icon="languages" id="faq-language" :label="uiText('candidate.settings.language')" :disabled="busy" class="max-w-xs" required>
        <FormSelect v-model="faqLocale" flag-kind="language" :options="faqLocales" />
      </FormField>
      <UiLoadingState v-if="loading" :label="uiText('common.ui.loading')" />
      <template v-else-if="resultError">
        <UiAlert variant="danger" :message="resultError" announce />
        <UiButton icon="refresh" variant="secondary" class="justify-self-start" @click="load">{{ uiText('jobs.search.retry') }}</UiButton>
      </template>
      <template v-else>
        <p v-if="faqRevision" class="text-secondary">{{ uiText(`enums.translation_status.${faqRevision.status}.label`) }}</p>
        <p v-else class="text-secondary">{{ uiText('admin.faq.starter') }}</p>
        <time v-if="faqRevision?.published_at" :datetime="faqRevision.published_at" class="text-sm text-secondary">
          {{ formatDate(faqRevision.published_at, { dateStyle: 'medium' }, language.current) }}
        </time>
        <UiAlert v-if="error && !editing" variant="danger" :message="error" announce />
        <UiButton icon="edit" class="justify-self-start" :loading="busy" :loading-label="uiText('components.loading')" @click="editFaq">{{ uiText('admin.faq.edit') }}</UiButton>
      </template>
    </UiCard>
    <UiDataTable table-key="admin.content" v-else :columns="columns" :rows="data ?? []" :loading="loading" :error="resultError" :caption="uiText('admin.ui.public-content')"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" @retry="load" @update:page="showPage">
      <template #cell-locale="{ value }"><UiFlagLabel :locale="value" :label="value" /></template>
      <template #cell-published_at="{ value }">{{ value ? uiText('common.ui.published') : uiText('offers.status.draft') }}</template>
      <template #cell-edit="{ row }"><UiButton icon="edit" variant="secondary" size="sm" @click="edit(row)">{{ uiText('common.ui.edit') }}</UiButton></template>
    </UiDataTable>
    <UiModal v-model:open="editing" size="lg" :busy="busy" :close-label="uiText('common.ui.close')"
      :title="uiText(faq ? 'navigation.footer.help' : newContent ? 'admin.ui.new-content' : 'admin.ui.public-content')">
      <UiForm validation-route="audience.admin.content.draft" class="grid gap-4 sm:grid-cols-2" @submit="save">
        <FormErrorSummary :errors="fieldErrors" :field-ids="{ body_document: 'platform-content-body' }" focus-on-error class="sm:col-span-2" />
        <FormField v-if="!faq" id="platform-content-slug" name="slug" :label="uiText('admin.ui.slug')" :error="fieldErrors.slug" :readonly="!newContent || busy" required>
          <FormIdentifierInput v-model="form.slug" :source="form.title" :maxlength="80" pattern="[a-z0-9][a-z0-9\-]{0,79}" :data-autofocus="newContent ? '' : undefined" />
        </FormField>
        <FormField v-if="!faq" id="platform-content-locale" name="locale" :label="uiText('admin.ui.locale')" :error="fieldErrors.locale" :readonly="!newContent || busy" required>
          <FormInput v-model.trim="form.locale" maxlength="42" dir="ltr" spellcheck="false"><template #prefix><UiCountryFlag :locale="form.locale" /></template></FormInput>
        </FormField>
        <FormField id="platform-content-title" name="title" class="sm:col-span-2" :label="uiText('common.ui.title')" :error="fieldErrors.title" :readonly="busy" required>
          <FormInput v-model.trim="form.title" maxlength="150" :data-autofocus="newContent && !faq ? undefined : ''" />
        </FormField>
        <div v-if="structuredFaq" id="platform-content-body" class="grid gap-2 sm:col-span-2" tabindex="-1">
          <FaqQuestionsEditor v-model="form.body" :disabled="busy" />
        </div>
        <FormField v-else id="platform-content-body" name="body" :label="language.text('navigation.admin.content')" class="sm:col-span-2"
          :error="fieldErrors.body_document ?? fieldErrors.body" :disabled="busy" required>
          <FormRichTextEditor v-model="form.body" format="json" />
        </FormField>
        <p v-if="current" class="sm:col-span-2 text-sm text-secondary">{{ uiText(`enums.translation_status.${current.status}.label`) }}</p>
        <UiAlert v-if="error" variant="danger" :message="error" class="sm:col-span-2" announce />
        <div class="flex flex-wrap justify-end gap-2 sm:col-span-2">
          <UiButton icon="close" variant="secondary" :disabled="busy" @click="editing = false">{{ uiText('editor.cancel') }}</UiButton>
          <UiButton icon="save" type="submit" :loading="busy" :loading-label="uiText('components.loading')">{{ uiText('admin.ui.save-content') }}</UiButton>
          <UiButton icon="tasks" v-for="operation in actions" :key="operation" variant="secondary" :disabled="busy || dirty"
            @click="operation === TranslationTransition.Publish ? confirmation = true : move(operation)">{{ uiText(`enums.translation_transition.${operation}.label`) }}</UiButton>
        </div>
      </UiForm>
      <section v-if="current" class="mt-5 space-y-3 border-t border-subtle pt-4">
        <details>
          <summary class="cursor-pointer font-semibold">{{ uiText('admin.content.history') }}</summary>
          <ul class="mt-3 space-y-2">
            <li v-for="revision in revisions" :key="revision.version" class="flex flex-wrap items-center gap-2">
              <span>{{ uiText('common.ui.version-value1', undefined, { value1: revision.version }) }} · {{ uiText(`enums.translation_status.${revision.status}.label`) }}</span>
              <time v-if="faq && revision.created_at" :datetime="revision.created_at" class="text-sm text-secondary">
                {{ formatDate(revision.created_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}
              </time>
              <UiButton icon="view" size="sm" variant="ghost" :disabled="busy" @click="preview = revision">{{ uiText('common.ui.preview') }}</UiButton>
              <UiButton icon="restore" v-if="revision.version !== current.version && allowed(TranslationTransition.Restore)" size="sm" variant="secondary" :disabled="busy || dirty"
                @click="move(TranslationTransition.Restore, revision.version)">{{ uiText('admin.translations.restoreDraft') }}</UiButton>
            </li>
          </ul>
          <UiPagination :page="historyPage" :last-page="historyMeta?.last_page ?? 1" :disabled="busy" @update:page="(next) => run(() => loadHistory(next))" />
        </details>
        <UiButton icon="add" v-if="!faq" variant="ghost" :disabled="dirty || busy" @click="edit({ slug: form.slug }, true)">{{ uiText('admin.content.addTranslation') }}</UiButton>
        <article v-if="preview" :lang="preview.locale" dir="auto" class="space-y-2 rounded-lg border border-subtle p-4">
          <UiHeading as="h3" size="sm">{{ preview.title }}</UiHeading>
          <RichTextContent :value="preview.body_document ?? preview.body" />
        </article>
      </section>
    </UiModal>
    <UiConfirmDialog v-if="confirmation" open :title="uiText('admin.content.publishTitle')" :description="uiText('admin.content.publishDescription')"
      :confirm-label="uiText('admin.translations.publish')" @cancel="confirmation = false" @confirm="move(TranslationTransition.Publish)" />
  </section>
</template>
