<script setup>
import { onMounted, reactive, ref } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import SettingsSection from '@/components/ui/SettingsSection.vue';
import { errorMessage } from '@/services/api';
import { adminApi } from '../api';
import { copy } from '../copy';

const values = reactive({ registration_enabled: true, maintenance_banner: '', max_active_jobs_per_employer: 0 });
const loading = ref(true);
const loaded = ref(false);
const error = ref('');
const saved = ref(false);
const busy = ref(false);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        Object.assign(values, (await adminApi.get('/settings')).data);
        loaded.value = true;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        loading.value = false;
    }
}

async function save() {
    busy.value = true;
    saved.value = false;
    error.value = '';
    try {
        Object.assign(values, (await adminApi.patch('/settings', values)).data);
        saved.value = true;
    } catch (failure) {
        error.value = errorMessage(failure);
    } finally {
        busy.value = false;
    }
}

onMounted(load);
</script>

<template>
  <section class="max-w-4xl space-y-5">
    <PageHeader :title="copy.pages.settings.title" :description="copy.pages.settings.description" />
    <StateBlock v-if="loading" state="loading" />
    <StateBlock v-else-if="error && !loaded" state="error" :message="error" action-label="Reload settings" @action="load" />
    <form v-else class="space-y-5" @submit.prevent="save">
      <SettingsSection title="Platform settings">
        <div class="space-y-4 text-sm">
          <label class="flex items-center gap-2 font-medium"><input v-model="values.registration_enabled" type="checkbox" class="rounded" />Allow new registrations</label>
          <label class="block font-medium">Maintenance banner
            <textarea v-model.trim="values.maintenance_banner" maxlength="500" rows="3" class="mt-1 block w-full rounded-md border-slate-300 text-sm" />
          </label>
          <label class="block font-medium">Maximum active vacancies per company
            <input v-model.number="values.max_active_jobs_per_employer" required type="number" min="0" max="10000" class="mt-1 block rounded-md border-slate-300 text-sm" />
            <span class="mt-1 block font-normal text-slate-600">Use zero for unlimited vacancies.</span>
          </label>
        </div>
      </SettingsSection>
      <button :disabled="busy" type="submit" class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Save settings</button>
      <p v-if="error" role="alert" class="text-sm text-red-700">{{ error }}</p>
      <p v-if="saved" role="status" class="text-sm text-emerald-700">Settings saved.</p>
    </form>
  </section>
</template>
