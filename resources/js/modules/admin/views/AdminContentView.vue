<script setup>
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import DataTable from '@/components/tables/DataTable.vue';
import FormField from '@/components/forms/FormField.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import { errorMessage } from '@/services/api';
import { useLanguageStore } from '@/stores/language';
import { adminApi } from '../api';
import { copy } from '../copy';
import { useAdminQuery } from '../useAdminQuery';

const editing = ref(false);
const language = useLanguageStore();
const busy = ref(false);
const error = ref('');
const fieldErrors = ref({});
const page = ref(1);
const form = reactive({});
const { data, meta, loading, error: resultError, load } = useAdminQuery((signal) => adminApi.get('/content', { params: { page: page.value }, signal }));
const columns = [
    { key: 'title', label: 'Title' }, { key: 'slug', label: 'Slug' }, { key: 'locale', label: 'Locale' },
    { key: 'published_at', label: 'Status' }, { key: 'edit', label: 'Edit' },
];

function edit(row = {}) {
    editing.value = true;
    error.value = '';
    fieldErrors.value = {};
    Object.assign(form, {
        slug: row.slug ?? '', locale: row.locale ?? 'en', title: row.title ?? '',
        body: row.body_document ?? row.body ?? '', published: !!row.published_at,
    });
}

function showPage(next) {
    page.value = next;
    load();
}

async function save() {
    busy.value = true;
    error.value = '';
    fieldErrors.value = {};
    try {
        const { slug, locale, title, body, published } = form;
        const content = typeof body === 'string' ? { body } : { body_document: body };
        await adminApi.put(`/content/${encodeURIComponent(slug)}/${encodeURIComponent(locale)}`, { title, published, ...content });
        editing.value = false;
        await load();
    } catch (failure) {
        fieldErrors.value = failure?.response?.data?.errors ?? {};
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(load);
</script>

<template>
  <section class="mx-auto max-w-screen-xl space-y-4">
    <PageHeader :title="copy.pages.content.title" :description="copy.pages.content.description">
      <template #actions><button type="button" class="rounded-md bg-primary px-4 py-2 text-sm font-semibold text-on-primary" @click="edit()">New content</button></template>
    </PageHeader>
    <DataTable :columns="columns" :rows="data ?? []" :loading="loading" :error="resultError" caption="Public content"
      :page="meta?.current_page ?? 1" :last-page="meta?.last_page ?? 1" :total="meta?.total ?? null" @retry="load" @update:page="showPage">
      <template #cell-published_at="{ value }">{{ value ? 'Published' : 'Draft' }}</template>
      <template #cell-edit="{ row }"><button type="button" class="rounded-md border border-control px-2.5 py-1 text-xs font-semibold" @click="edit(row)">Edit</button></template>
    </DataTable>
    <form v-if="editing" class="grid gap-4 rounded-xl border border-subtle bg-surface p-5 text-sm sm:grid-cols-2" @submit.prevent="save">
      <label class="font-medium">Slug<input v-model.trim="form.slug" required pattern="[a-z0-9][a-z0-9\-]{0,79}" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium">Locale<input v-model.trim="form.locale" required maxlength="12" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <label class="font-medium sm:col-span-2">Title<input v-model.trim="form.title" required maxlength="150" class="mt-1 block w-full rounded-md border-control text-sm" /></label>
      <FormField id="platform-content-body" name="body" :label="language.text('navigation.admin.content')" class="sm:col-span-2"
        :error="fieldErrors.body_document ?? fieldErrors.body" :disabled="busy" required>
        <FormRichTextEditor v-model="form.body" format="json" />
      </FormField>
      <label class="flex items-center gap-2 font-medium"><input v-model="form.published" type="checkbox" class="rounded" />Published</label>
      <div class="flex justify-end gap-2">
        <button type="button" class="rounded-md border border-control px-3 py-2" @click="editing = false">Cancel</button>
        <button :disabled="busy" type="submit" class="rounded-md bg-primary px-4 py-2 font-semibold text-on-primary disabled:opacity-50">Save content</button>
      </div>
      <p v-if="error" role="alert" class="text-danger sm:col-span-2">{{ error }}</p>
    </form>
  </section>
</template>
