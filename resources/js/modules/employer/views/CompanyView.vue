<script setup>
import { computed, reactive, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import LocationSelector from '@/components/forms/LocationSelector.vue';
import { useGeographyLabels } from '@/modules/geography/labels';
import VerificationDocuments from '../components/VerificationDocuments.vue';
import WorkspaceStatus from '../components/WorkspaceStatus.vue';
import OperationNotice from '../components/OperationNotice.vue';
import { employerApi } from '../api';
import api from '@/services/api';
import { field, humanize, panel, primaryButton, useWorkspaceData, useOperation } from '../workspace';

const router = useRouter();
const { data, error, loading, load, params, scoped } = useWorkspaceData('/company');
const { saving, notice, problem, submit } = useOperation();
const form = reactive({});
const { text: geoText } = useGeographyLabels();
const companyLocation = computed(() => ({
    country: form.country_code || null, region: form.region_id || null, city: form.city_id || null,
}));

function selectLocation(location) {
    Object.assign(form, { country_code: location.country, region_id: location.region, city_id: location.city });
}
const creating = computed(() => data.value === null);
const basicFields = {
    name: ['Company name', 'text'], website: ['Website', 'url'], logo: ['Logo URL', 'url'], cover_url: ['Cover URL', 'url'],
};
const legalFields = {
    legal_name: ['Legal name', 'text'], registration_number: ['Registration number', 'text'],
    vat_number: ['VAT number', 'text'],
    legal_address: ['Registered address', 'text'], office_address: ['Office address', 'text'],
    founded_year: ['Year founded', 'number'], industry: ['Industry', 'text'],
    size: ['Company size', 'text'], employee_count: ['Number of employees', 'number'],
    phone: ['Phone', 'tel'], email: ['Email', 'email'],
};
const textFields = {
    description: 'About the company', history: 'Company history', mission: 'Mission', culture: 'Company culture',
    work_conditions: 'Working conditions', benefits: 'Benefits', development: 'Professional development', hiring_process: 'Hiring process',
};
const mediaFields = { social_links: 'Social profile URLs', office_photos: 'Office photo URLs' };
const sections = computed(() => creating.value
    ? [{ label: 'Company details', fields: Object.fromEntries(Object.entries(basicFields).filter(([key]) => key !== 'cover_url')) }]
    : [{ label: 'Public identity', fields: basicFields }, { label: 'Company details', fields: legalFields }]);

function apply(values) {
    for (const key of [...Object.keys(basicFields), ...Object.keys(legalFields), ...Object.keys(textFields)]) {
        form[key] = values?.[key] ?? values?.profile?.[key] ?? '';
    }
    form.country = values?.profile?.country ?? null;
    form.country_code = values?.profile?.country_code ?? null;
    form.region_id = values?.profile?.region_id ?? null;
    form.city_id = values?.profile?.city_id ?? null;
    for (const key of Object.keys(mediaFields)) form[key] = values?.profile?.[key]?.join('\n') ?? '';
}

watch(data, apply, { immediate: true });

function save() {
    submit(async () => {
        if (creating.value) {
            const result = await api.post('/companies', { name: form.name, website: form.website || null, logo: form.logo || null, description: form.description || null });
            await router.replace(scoped('/employer/company', { company_id: String(result.data.id) }));
            window.dispatchEvent(new Event('employer-companies-updated'));
            return;
        }
        const payload = { ...form };
        const scopeChanged = ['country_code', 'region_id', 'city_id'].some((key) => payload[key] !== (data.value.profile[key] ?? null));
        delete payload.country;
        if (!scopeChanged) ['country_code', 'region_id', 'city_id'].forEach((key) => delete payload[key]);
        for (const key of Object.keys(mediaFields)) payload[key] = form[key].split(/\r?\n/).map((value) => value.trim()).filter(Boolean);
        for (const key of Object.keys(payload)) {
            if (payload[key] === '') payload[key] = null;
        }
        const result = await employerApi.patch('/company', payload, { params: params.value });
        apply(result.data);
        data.value = result.data;
        window.dispatchEvent(new Event('employer-companies-updated'));
    }, creating.value ? 'Company created.' : 'Company profile saved.');
}
</script>

<template>
  <PageHeader :title="creating ? 'Company profile' : data.name" description="Manage the company identity and the information applicants see." />
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data?.verification" :class="panel" class="mb-5">
      <p class="text-sm font-semibold">Verification <span class="ml-2 rounded-full bg-surface-muted px-2 py-1 text-xs">{{ humanize(data.verification.status) }}</span></p>
      <p v-if="data.verification.note" class="mt-2 text-sm text-secondary">{{ data.verification.note }}</p>
      <p v-if="data.verification.publishing_restricted" class="mt-2 text-sm text-danger">Vacancy publication is restricted.</p>
    </div>

    <form class="max-w-4xl space-y-5" @submit.prevent="save">
      <fieldset v-for="section in sections" :key="section.label" :class="panel" :disabled="!creating && !data?.can_manage">
        <legend class="px-2 font-semibold text-strong">{{ section.label }}</legend>
        <div v-if="section.fields === legalFields" class="mb-4 space-y-2">
          <LocationSelector id="company_location" :label="geoText('registeredCountry')" :model-value="companyLocation" @update:model-value="selectLocation" />
          <p v-if="!form.country_code && form.country" class="text-sm text-secondary">{{ form.country }}</p>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <label v-for="([label, type], key) in section.fields" :key="key" class="space-y-1 text-sm font-medium">
            <span>{{ label }}</span>
            <input v-model="form[key]" :type="type" :class="field" :required="key === 'name'" maxlength="255">
          </label>
        </div>
      </fieldset>
      <fieldset :class="panel" :disabled="!creating && !data?.can_manage">
        <legend class="px-2 font-semibold text-strong">Public profile</legend>
        <div class="grid gap-4 sm:grid-cols-2">
          <label v-for="(label, key) in (creating ? { description: textFields.description } : textFields)" :key="key" class="space-y-1 text-sm font-medium">
            <span>{{ label }}</span>
            <textarea v-model="form[key]" rows="3" maxlength="10000" :class="field" />
          </label>
          <template v-if="!creating">
            <label v-for="(label, key) in mediaFields" :key="key" class="space-y-1 text-sm font-medium">
              <span>{{ label }} (one per line)</span>
              <textarea v-model="form[key]" rows="3" :class="field" />
            </label>
          </template>
        </div>
      </fieldset>
      <OperationNotice :notice="notice" :problem="problem" />
      <button v-if="creating || data?.can_manage" type="submit" :disabled="saving" :class="primaryButton">{{ creating ? 'Create company' : 'Save company profile' }}</button>
    </form>
    <VerificationDocuments v-if="data?.can_manage" class="mt-5" :company-id="data.id" />
  </WorkspaceStatus>
</template>
