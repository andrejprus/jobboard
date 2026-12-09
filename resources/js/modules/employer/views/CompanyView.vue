<script setup>
import { computed, reactive, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHeader from '@/components/ui/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import FormField from '@/components/forms/FormField.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import LocationSelector from '@/components/forms/LocationSelector.vue';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useGeographyLabels } from '@/modules/geography/labels';
import { useLanguageStore } from '@/stores/language';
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
const fieldErrors = reactive({});
const { text: t } = useLanguageStore();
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
const sections = computed(() => {
    const descriptions = { id: 'company-public-profile', label: t('company.editor.descriptions') };
    if (creating.value) {
        const { cover_url: _cover, ...fields } = basicFields;
        return [{ id: 'company-details', label: t('auth.companyDetails'), fields }, descriptions];
    }

    return [descriptions,
        { id: 'company-details', label: 'Public identity', fields: basicFields },
        { id: 'company-legal-details', label: t('auth.companyDetails'), fields: legalFields },
        { id: 'company-media', label: t('company.editor.media') },
    ];
});

function apply(values) {
    for (const key of [...Object.keys(basicFields), ...Object.keys(legalFields)]) {
        form[key] = values?.[key] ?? values?.profile?.[key] ?? '';
    }
    for (const key of Object.keys(textFields)) form[key] = narrativeValue(values, key);
    form.country = values?.profile?.country ?? null;
    form.country_code = values?.profile?.country_code ?? null;
    form.region_id = values?.profile?.region_id ?? null;
    form.city_id = values?.profile?.city_id ?? null;
    for (const key of Object.keys(mediaFields)) form[key] = values?.profile?.[key]?.join('\n') ?? '';
}

watch(data, apply, { immediate: true });

function narrativeValue(values, key) {
    const source = key === 'description' ? values : values?.profile;
    return source?.[`${key}_document`] ?? source?.[key] ?? '';
}

function narrativeChanges(keys) {
    const changes = {};
    for (const key of keys) {
        const value = form[key];
        if (JSON.stringify(value) === JSON.stringify(narrativeValue(data.value, key))) continue;

        if (typeof value === 'string') {
            changes[key] = value || null;
        } else if (richTextPlain(value).trim()) {
            changes[`${key}_document`] = value;
        } else {
            changes[key] = null;
        }
    }
    return changes;
}

function save() {
    for (const key of Object.keys(fieldErrors)) delete fieldErrors[key];
    submit(async () => {
        try {
            await persist();
        } catch (failure) {
            Object.assign(fieldErrors, failure?.response?.data?.errors ?? {});
            throw failure;
        }
    }, creating.value ? 'Company created.' : 'Company profile saved.');
}

async function persist() {
    if (creating.value) {
        const result = await api.post('/companies', {
            name: form.name, website: form.website || null, logo: form.logo || null,
            ...narrativeChanges(['description']),
        });
        await router.replace(scoped('/employer/company', { company_id: String(result.data.id) }));
        window.dispatchEvent(new Event('employer-companies-updated'));
        return;
    }
    const keys = Object.keys(textFields);
    const payload = { ...form };
    for (const key of keys) delete payload[key];
    Object.assign(payload, narrativeChanges(keys));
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
}
</script>

<template>
  <PageHeader :title="creating ? 'Company profile' : data.name" description="Manage the company identity and the information applicants see.">
    <template v-if="!loading && !error" #actions>
      <UiButton href="#company-public-profile" variant="secondary">{{ t('company.editor.descriptions') }}</UiButton>
      <UiButton v-if="!creating" href="#company-details" variant="secondary">{{ t('auth.companyDetails') }}</UiButton>
    </template>
  </PageHeader>
  <WorkspaceStatus :loading="loading" :error="error" @retry="load">
    <div v-if="data?.verification" :class="panel" class="mb-5">
      <p class="text-sm font-semibold">Verification <span class="ml-2 rounded-full bg-surface-muted px-2 py-1 text-xs">{{ humanize(data.verification.status) }}</span></p>
      <p v-if="data.verification.note" class="mt-2 text-sm text-secondary">{{ data.verification.note }}</p>
      <p v-if="data.verification.publishing_restricted" class="mt-2 text-sm text-danger">Vacancy publication is restricted.</p>
    </div>

    <form class="max-w-4xl space-y-5" @submit.prevent="save">
      <fieldset v-for="section in sections" :id="section.id" :key="section.id" :class="panel" class="scroll-mt-20" tabindex="-1"
        :disabled="!creating && !data?.can_manage">
        <legend class="px-2 font-semibold text-strong">{{ section.label }}</legend>
        <div v-if="section.id === 'company-public-profile'" class="grid gap-4">
          <FormField v-for="(label, key) in (creating ? { description: textFields.description } : textFields)" :id="`company-${key}`" :key="key"
            :name="key" :label="label" :disabled="saving || (!creating && !data?.can_manage)"
            :error="fieldErrors[`${key}_document`] ?? fieldErrors[key]">
            <FormRichTextEditor v-model="form[key]" format="json" />
          </FormField>
        </div>
        <div v-else-if="section.id === 'company-media'" class="grid gap-4 sm:grid-cols-2">
          <label v-for="(label, key) in mediaFields" :key="key" class="space-y-1 text-sm font-medium">
            <span>{{ label }} (one per line)</span>
            <textarea v-model="form[key]" rows="3" :class="field" />
          </label>
        </div>
        <template v-else>
          <div v-if="section.id === 'company-legal-details'" class="mb-4 space-y-2">
            <LocationSelector id="company_location" :label="geoText('registeredCountry')" :model-value="companyLocation" @update:model-value="selectLocation" />
            <p v-if="!form.country_code && form.country" class="text-sm text-secondary">{{ form.country }}</p>
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <label v-for="([label, type], key) in section.fields" :key="key" class="space-y-1 text-sm font-medium">
              <span>{{ label }}</span>
              <input v-model="form[key]" :type="type" :class="field" :required="key === 'name'" maxlength="255">
            </label>
          </div>
        </template>
      </fieldset>
      <OperationNotice :notice="notice" :problem="problem" />
      <button v-if="creating || data?.can_manage" type="submit" :disabled="saving" :class="primaryButton">{{ creating ? 'Create company' : 'Save company profile' }}</button>
    </form>
    <VerificationDocuments v-if="data?.can_manage" class="mt-5" :company-id="data.id" />
  </WorkspaceStatus>
</template>
