<script setup>
import { validationErrors } from '@/components/forms/validationErrors';
import { listContent, saveContent } from '@/modules/admin/api';
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import { useCopy } from '../../../localization/cabinets/admin';
import { useAdminQuery } from '../composables/useAdminQuery';

const copy = useCopy();
const editing = ref(false);
const newContent = ref(false);
const language = useLanguageStore();
const busy = ref(false);
const error = ref('');
const saved = ref(false);
const fieldErrors = ref({});
const page = ref(1);
const form = reactive({});
const { data, meta, loading, error: resultError, load } = useAdminQuery((signal) => listContent({ params: { page: page.value }, signal }));
const columns = [
    { key: 'title', labelKey: 'common.ui.title' }, { key: 'slug', labelKey: 'admin.ui.slug' }, { key: 'locale', labelKey: 'admin.ui.locale' },
    { key: 'published_at', labelKey: 'common.ui.status' }, { key: 'edit', labelKey: 'common.ui.edit' },
];

function edit(row = {}) {
    newContent.value = !row.slug;
    error.value = '';
    saved.value = false;
    fieldErrors.value = {};
    Object.assign(form, {
        slug: row.slug ?? '', locale: row.locale ?? language.current, title: row.title ?? '',
        body: row.body_document ?? row.body ?? '', published: !!row.published_at,
    });
    editing.value = true;
}

function showPage(next) {
    page.value = next;
    load();
}

async function save() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    fieldErrors.value = {};
    try {
        const { slug, locale, title, body, published } = form;
        const content = typeof body === 'string' ? { body } : { body_document: body };
        await saveContent(encodeURIComponent(slug), encodeURIComponent(locale), { title, published, ...content });
        editing.value = false;
        saved.value = true;
        await load();
    } catch (failure) {
        fieldErrors.value = validationErrors(failure);
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(load);

const { text: uiText } = useLanguageStore();
</script>

<template>
  <section class="mx-auto max-w-screen-xl space-y-4">
    <PageHeader :title="copy.pages.content.title" :description="copy.pages.content.description">
      <template #actions><UiButton @click="edit()">{{ uiText('admin.ui.new-content') }}</UiButton></template>
    </PageHeader>
    <UiAlert v-if="saved" variant="success" :message="uiText('admin.content.saved')" announce />
    <UiDataTable :columns="columns" :rows="data ?? []" :loading="loading" :error="resultError" :caption="uiText('admin.ui.public-content')"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" @retry="load" @update:page="showPage">
      <template #cell-published_at="{ value }">{{ value ? uiText('common.ui.published') : uiText('offers.status.draft') }}</template>
      <template #cell-edit="{ row }"><UiButton variant="secondary" size="sm" @click="edit(row)">{{ uiText('common.ui.edit') }}</UiButton></template>
    </UiDataTable>
    <UiModal v-model:open="editing" size="lg" :busy="busy" :close-label="uiText('common.ui.close')"
      :title="uiText(newContent ? 'admin.ui.new-content' : 'admin.ui.public-content')">
      <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
        <FormField id="platform-content-slug" :label="uiText('admin.ui.slug')" :error="fieldErrors.slug" :readonly="!newContent || busy" required>
          <FormInput v-model.trim="form.slug" maxlength="80" pattern="[a-z0-9][a-z0-9\-]{0,79}" :data-autofocus="newContent ? '' : undefined" />
        </FormField>
        <FormField id="platform-content-locale" :label="uiText('admin.ui.locale')" :error="fieldErrors.locale" :readonly="!newContent || busy" required>
          <FormInput v-model.trim="form.locale" maxlength="42" dir="ltr" spellcheck="false" />
        </FormField>
        <FormField id="platform-content-title" class="sm:col-span-2" :label="uiText('common.ui.title')" :error="fieldErrors.title" :readonly="busy" required>
          <FormInput v-model.trim="form.title" maxlength="150" :data-autofocus="newContent ? undefined : ''" />
        </FormField>
        <FormField id="platform-content-body" name="body" :label="language.text('navigation.admin.content')" class="sm:col-span-2"
          :error="fieldErrors.body_document ?? fieldErrors.body" :disabled="busy" required>
          <FormRichTextEditor v-model="form.body" format="json" />
        </FormField>
        <FormCheckbox v-model="form.published" :label="uiText('common.ui.published')" :disabled="busy" />
        <UiAlert v-if="error" variant="danger" :message="error" class="sm:col-span-2" announce />
        <div class="flex flex-wrap justify-end gap-2 sm:col-span-2">
          <UiButton variant="secondary" :disabled="busy" @click="editing = false">{{ uiText('editor.cancel') }}</UiButton>
          <UiButton type="submit" :loading="busy" :loading-label="uiText('components.loading')">{{ uiText('admin.ui.save-content') }}</UiButton>
        </div>
      </form>
    </UiModal>
  </section>
</template>
