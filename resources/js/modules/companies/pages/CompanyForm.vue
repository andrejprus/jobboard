<script setup>
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { useCompanyChanges } from '@/components/companies/useCompanyChanges';
import { managedCollections, removedCompanyRows } from '@/components/companies/removedCompanyRows';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import * as apiRoutes from '@/generated/apiRoutes';

import UiForm from '@/components/forms/UiForm.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { CompanyMediaType, CompanyVerificationStatus, PublicEnumGroup } from '@/generated/enums';
import { createCompany, saveCompany } from '@/modules/companies/api';
import { defineAsyncComponent, computed, nextTick, reactive, ref, watch } from 'vue';
import { onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import FormIdentifierInput from '@/components/forms/FormIdentifierInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import FormTextarea from '@/components/forms/FormTextarea.vue';
import EnumSelect from '@/components/forms/EnumSelect.vue';
import FormLocationSelect from '@/components/forms/FormLocationSelect.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { richTextPlain } from '@/components/forms/richTextContent';
import { useGeographyLabels } from '@/modules/geography/labels';
import { useLanguageStore } from '@/stores/language';
import { useReferenceName } from '@/components/forms/referenceNames';
import VerificationDocuments from '@/components/companies/VerificationDocuments.vue';
import CompanyMediaEditor from '@/components/companies/CompanyMediaEditor.vue';
import { basicFields, legalFields, privacyFields } from '../components/manager/companyManagementFields';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import OperationNotice from '@/components/feedback/OperationNotice.vue';
import { humanize, panel, useWorkspaceData } from '@/composables/employerWorkspace';

const CompanyDocuments = defineAsyncComponent(() => import('../components/documents/CompanyDocuments.vue'));
const CompanyTeamProfile = defineAsyncComponent(() => import('../components/manager/CompanyTeamProfile.vue'));
const CompanyProfileManager = defineAsyncComponent(() => import('../components/manager/CompanyProfileManager.vue'));
const FormRichTextEditor = defineAsyncComponent(() => import('@/components/forms/FormRichTextEditor.vue'));

const router = useRouter();
const route = useRoute();
const newCompany = computed(() => route.query.create === '1');
const { data, error, errorState, loading, load, params } = useWorkspaceData(
    () => newCompany.value ? null : apiRoutes.audienceEmployerCompanyShow(),
);
function companyRoute(id, create = false) {
    return {
        name: 'employer.company',
        query: {
            company_id: id != null ? String(id) : undefined,
            create: create ? '1' : undefined,
            setup: route.query.setup === '1' ? '1' : undefined,
        },
    };
}
const { saving, notice, problem, errors, submitChange, dialog, confirmation } = useCompanyChanges();
const form = reactive({});
const management = ref(null);
const managementBaseline = ref(null);
const managedProfileFields = [
    ...Object.keys(basicFields), ...Object.keys(legalFields),
    'profile_visibility', 'privacy', 'translations', 'work_modes', 'employment_types', 'workplace', 'career', 'compensation', 'settings',
];
const language = useLanguageStore();
const languageName = useReferenceName('language');
const { text: t } = language;
const { text: geoText } = useGeographyLabels();
const verificationLabels = {
    unverified: 'common.status.unverified',
    [CompanyVerificationStatus.Pending]: 'candidate.status.pending',
    [CompanyVerificationStatus.DocumentsRequested]: 'employer.verification.documentsRequested',
    [CompanyVerificationStatus.Verified]: 'common.status.verified',
    [CompanyVerificationStatus.Rejected]: 'candidate.status.rejected',
};
const verificationLabel = (status) => verificationLabels[status] ? t(verificationLabels[status]) : humanize(status);
const locale = () => language.current;
const industries = useReferenceOptions('industries', { locale });
const languages = useReferenceOptions('languages', { locale, valueKey: 'code' });
const creating = computed(() => data.value === null);
const editable = computed(() => creating.value || data.value?.can_manage);
const locationKeys = ['country_code', 'region_id', 'city_id'];
const companyLocation = computed(() => ({
    country: form.country_code || null, region: form.region_id || null, city: form.city_id || null,
}));

const identity = {
    name: ['auth.companyName', 'text', 200],
    slug: ['company.editor.slug', 'text', 200],
    website: ['company.editor.field.website', 'url', 255],
    logo: ['company.editor.field.logo', 'url', 255],
    cover_url: ['company.editor.field.cover_url', 'url', 255],
    employee_count: ['company.editor.field.employee_count', 'number'],
    founded_year: ['company.editor.field.founded_year', 'number'],
};
const legal = {
    legal_name: ['company.editor.field.legal_name', 'text', 250],
    registration_number: ['company.editor.field.registration_number', 'text', 100],
    vat_number: ['company.editor.field.vat_number', 'text', 100],
    legal_address: ['company.editor.field.legal_address', 'text', 255],
    office_address: ['company.editor.field.office_address', 'text', 255],
    email: ['common.ui.email', 'email', 255],
    phone: ['company.public.phone', 'tel', 100],
};
const contact = {
    public_address: ['company.editor.publicAddress', 'text', 255],
    postal_code: ['company.editor.postalCode', 'text', 20],
    public_email: ['company.editor.publicEmail', 'email', 255],
    public_phone: ['company.editor.publicPhone', 'tel', 100],
    office_hours: ['company.public.field.office_hours', 'text', 255],
    office_latitude: ['company.public.field.office_latitude', 'number'],
    office_longitude: ['company.public.field.office_longitude', 'number'],
    arrival_instructions: ['company.public.field.arrival_instructions', 'textarea', 2000],
    accessibility_info: ['company.public.field.accessibility_info', 'textarea', 2000],
    careers_url: ['company.public.field.careers_url', 'url', 255],
    linkedin_url: ['company.editor.linkedin', 'url', 255],
    facebook_url: ['company.editor.facebook', 'url', 255],
};
const narratives = {
    description: 'company.editor.field.description', history: 'company.editor.field.history', mission: 'company.public.field.mission',
    culture: 'company.editor.field.culture', work_conditions: 'company.public.field.work_conditions',
    benefits: 'company.public.field.benefits', development: 'company.public.field.development', hiring_process: 'editor.hiringProcess',
};
const additionalNarratives = Object.fromEntries(Object.entries(narratives).filter(([key]) => key !== 'description'));
const lists = { social_links: 'company.editor.field.social_links', office_photos: 'company.editor.field.office_photos' };
const fields = [...Object.keys(identity), ...Object.keys(legal), ...Object.keys(contact), 'short_description', 'products_services', 'industry_id', 'company_size', 'company_languages', ...locationKeys];
const current = (key) => data.value?.[key] ?? data.value?.profile?.[key] ?? null;
const media = computed(() => data.value?.media ?? []);
const manageIdentity = computed(() => Object.fromEntries(Object.entries(identity).filter(([key]) =>
    (key !== 'logo' || !media.value.some((item) => item.type === CompanyMediaType.Logo)) &&
    (key !== 'cover_url' || !media.value.some((item) => item.type === CompanyMediaType.Cover)))));
const sections = computed(() => [
    { id: 'company-details', icon: 'companies', label: t('company.editor.publicIdentity'), fields: manageIdentity.value },
    { id: 'company-public-profile', icon: 'document', label: t('company.editor.descriptions') },
    { id: 'company-legal-details', icon: 'security', label: t('auth.companyDetails'), fields: legal },
    { id: 'company-contact', icon: 'messages', label: t('company.public.contact'), fields: contact },
    { id: 'company-media-links', icon: 'photo', label: t('company.editor.media') },
]);

const industryOptions = computed(() => {
    const currentIndustry = current('industry_id');
    if (!currentIndustry) return industries.options.value;
    const listed = industries.options.value.some(({ value }) => value === currentIndustry);
    return listed ? industries.options.value : [
        { value: currentIndustry, label: data.value?.profile?.industry || t(industries.loading.value ? 'common.ui.loading' : 'common.reference.unavailable') },
        ...industries.options.value,
    ];
});
const languageOptions = computed(() => [
    ...languages.options.value,
    ...(current('company_languages') ?? []).filter((code) => !languages.options.value.some(({ value }) => value === code))
        .map((code) => ({ value: code, label: languageName(code) })),
]);

function selectLocation(location) {
    Object.assign(form, { country_code: location.country, region_id: location.region, city_id: location.city });
}

function narrativeValue(key) {
    const source = key === 'description' ? data.value : data.value?.profile;
    return source?.[`${key}_document`] ?? source?.[key] ?? '';
}

function clone(value) {
    return JSON.parse(JSON.stringify(value));
}

function managementData() {
    const profile = Object.fromEntries(managedProfileFields.map((key) => [key, current(key)]));
    profile.profile_visibility ??= 'public';
    profile.privacy = Object.fromEntries(privacyFields.map((key) => [key, profile.privacy?.[key] ?? true]));
    for (const key of ['translations', 'workplace', 'career', 'compensation', 'settings']) profile[key] ??= {};
    for (const key of ['work_modes', 'employment_types']) profile[key] ??= [];
    for (const key of ['notification_preferences', 'application_notification_preferences', 'candidate_message_preferences']) {
        profile.settings[key] ??= {};
    }
    const collections = Object.fromEntries(managedCollections.map((key) => [key, data.value?.[key] ?? []]));
    collections.certifications = collections.certifications.map((certificate) => {
        const { verification_status: status, ...editable } = certificate;
        return status ? editable : certificate;
    });
    collections.catalog_selections = collections.catalog_selections.map((row) => ({ ...row, details: row.details ?? {} }));
    return clone({ profile, ...collections });
}

function apply() {
    for (const key of fields) form[key] = current(key);
    form.company_languages = current('company_languages') ?? [];
    for (const key of Object.keys(narratives)) form[key] = narrativeValue(key);
    for (const key of Object.keys(lists)) form[key] = current(key)?.join('\n') ?? '';
    managementBaseline.value = managementData();
    management.value = clone(managementBaseline.value);
}

watch(data, apply, { immediate: true });
watch([newCompany, () => params.value.company_id], () => {
    errors.value = {};
    notice.value = '';
    problem.value = '';
});

function focusSection(id) {
    const section = document.getElementById(id);
    section?.scrollIntoView?.({ block: 'start' });
    section?.focus({ preventScroll: true });
}

const listValues = computed(() => Object.fromEntries(Object.keys(lists).map((key) => [key,
    (form[key] ?? '').split(/\r?\n/).map((part) => part.trim()).filter(Boolean),
])));

function changes() {
    const payload = {};
    for (const key of fields) {
        if (key === 'slug' && !creating.value) continue;
        const value = typeof form[key] === 'string' ? form[key].trim() || null : form[key];
        if (JSON.stringify(value) !== JSON.stringify(current(key) ?? (key === 'company_languages' ? [] : null))) payload[key] = value;
    }
    for (const key of Object.keys(lists)) {
        const value = listValues.value[key];
        if (JSON.stringify(value) !== JSON.stringify(current(key) ?? [])) payload[key] = value;
    }
    for (const key of Object.keys(narratives)) {
        const value = form[key];
        if (JSON.stringify(value) === JSON.stringify(narrativeValue(key))) continue;
        if (typeof value !== 'string' && richTextPlain(value).trim()) payload[`${key}_document`] = value;
        else payload[key] = typeof value === 'string' && value.trim() ? value : null;
    }

    if (management.value) {
        const { profile, ...collections } = management.value;
        for (const [key, value] of Object.entries(profile)) {
            if (JSON.stringify(value) !== JSON.stringify(managementBaseline.value.profile[key])) payload[key] = value;
        }
        for (const [key, value] of Object.entries(collections)) {
            if (JSON.stringify(value) !== JSON.stringify(managementBaseline.value[key])) payload[key] = value;
        }
    }
    if (!creating.value && data.value?.profile_revision != null) payload.profile_revision = data.value.profile_revision;

    return payload;
}

function fieldError(key) {
    return errors.value[`${key}_document`] ?? errors.value[key] ??
        Object.entries(errors.value).find(([name]) => name.startsWith(`${key}.`))?.[1];
}

const removed = computed(() => removedCompanyRows(managementBaseline.value, management.value, t));
const openingCreated = ref(false);
const { canLeave } = useDraftGuard(
    () => editable.value && !loading.value && !error.value && Object.keys(changes()).some(key => key !== 'profile_revision'),
    () => saving.value, dialog,
);
onBeforeRouteUpdate((next, previous) => openingCreated.value || (
    previous.query.company_id === next.query.company_id && previous.query.create === next.query.create
) || canLeave());

async function save() {
    if (!editable.value || loading.value || error.value) return;
    const editingCompany = data.value?.id;
    const initial = creating.value;
    const source = route.fullPath;
    const prompt = removed.value.length ? () => ({
        title: t('employer.ui.save-company-profile'),
        description: t('confirmation.hiring.removeRows') + ' ' + removed.value.join(', '),
        confirmLabel: t('employer.ui.save-company-profile'), confirmIcon: 'save',
    }) : null;
    await submitChange(prompt, async () => {
        if (initial) {
            const result = await createCompany(changes());
            if (route.fullPath === source) {
                openingCreated.value = true;
                try {
                    await router.replace(companyRoute(result.data.id));
                } finally {
                    openingCreated.value = false;
                }
            }
        } else {
            const result = await saveCompany(changes(), { params: { ...params.value, company_id: editingCompany } });
            if (data.value?.id === editingCompany) data.value = result.data;
        }
        window.dispatchEvent(new Event('employer-companies-updated'));
    }, t(initial ? 'company.editor.created' : 'company.editor.saved'));
    await nextTick();
    document.querySelector('#company-form [aria-invalid="true"]')?.focus();
}

function setMedia(item, removing = false) {
    if (!data.value) return;
    const featured = item.type === CompanyMediaType.Logo || item.type === CompanyMediaType.Cover;
    data.value.media = media.value.filter((existing) => existing.id !== item.id && (!featured || existing.type !== item.type));
    if (!removing) data.value.media.push(item);
    const value = removing ? null : item.url;
    if (item.type === CompanyMediaType.Logo) form.logo = data.value.logo = value;
    if (item.type === CompanyMediaType.Cover) form.cover_url = data.value.profile.cover_url = value;
}

const numericLimits = {
    employee_count: { min: 0, max: 100000000 },
    founded_year: { min: 1000, max: new Date().getFullYear() },
    office_latitude: { min: -90, max: 90, step: 'any' },
    office_longitude: { min: -180, max: 180, step: 'any' },
};
</script>

<template>
  <PageHeader :title="newCompany ? t('employer.ui.create-company') : data?.name ?? t('navigation.employer.company')" :description="t('employer.company.intro')">
    <template v-if="!loading && !error" #actions>
      <UiButton v-if="data" icon="add" data-test="create-company" :to="companyRoute(data.id, true)" :disabled="saving">
        {{ t('employer.ui.create-company') }}
      </UiButton>
      <UiButton v-else-if="newCompany" icon="close" variant="secondary" :to="companyRoute(params.company_id)" :disabled="saving">
        {{ t('editor.cancel') }}
      </UiButton>
      <UiButton icon="view" v-if="data?.slug" :to="{ name: 'company-details', params: { slug: data.slug } }" variant="secondary">{{ t('company.editor.viewPublic') }}</UiButton>
    </template>
  </PageHeader>
  <WorkspaceStatus layout="form" :loading="loading" :error="error" :error-state="errorState" @retry="load">
    <UiRegion v-if="data?.verification" :class="panel" class="mb-5">
      <UiRegion class="ui-cluster">
        <UiText inherit class="text-sm font-semibold">{{ t('navigation.admin.verification') }}</UiText>
        <UiStatusBadge :status="data.verification.status" :label="verificationLabel(data.verification.status)" />
      </UiRegion>
      <UiText inherit v-if="data.verification.note" class="mt-2 text-sm text-secondary">{{ data.verification.note }}</UiText>
      <UiText inherit v-if="data.verification.publishing_restricted" class="mt-2 text-sm text-danger">{{ t('employer.ui.vacancy-publication-is-restricted') }}</UiText>
    </UiRegion>
    <UiForm :key="data?.id ?? 'create'" :validation-route="creating ? 'legacy.companies.store' : 'audience.employer.company.update'" :validation-values="{ ...form, ...listValues }" id="company-form" class="ui-editor-form" @submit="save">
      <UiRegion :class="panel" class="ui-editor-form">
        <UiRegion as="nav" layout="actions" :aria-label="t('navigation.employer.company')">
          <UiButton v-for="section in sections" :key="section.id" :icon="section.icon" size="sm" variant="secondary"
            @click="focusSection(section.id)">{{ section.label }}</UiButton>
          <UiButton v-if="management && editable" icon="settings" size="sm" variant="secondary"
            @click="focusSection('company-management')">{{ t('company.manager.title') }}</UiButton>
          <UiButton v-if="editable" icon="photo" size="sm" variant="secondary"
            @click="focusSection('company-media-uploads')">{{ t('company.editor.images') }}</UiButton>
          <UiButton v-if="data?.can_manage" icon="file" size="sm" variant="secondary"
            @click="focusSection('company-documents')">{{ t('company.management.documents') }}</UiButton>
        </UiRegion>
        <FormGroup v-for="section in sections" :id="section.id" :key="section.id" class="ui-editor-group scroll-mt-20" tabindex="-1" :disabled="!editable || saving" :icon="section.icon" :legend="section.label">
          <UiRegion v-if="section.id === 'company-public-profile'" class="ui-editor-form">
            <FormField id="company-description" name="description" :label="t(narratives.description)" :error="fieldError('description')" :disabled="saving || !editable">
              <FormRichTextEditor v-model="form.description" format="json" />
            </FormField>
            <FormField id="company-short_description" name="short_description" :label="t('company.editor.summary')" :error="fieldError('short_description')">
              <FormTextarea v-model="form.short_description" :maxlength="500" :rows="2" />
            </FormField>
            <FormField icon="companies" id="company-products_services" name="products_services" :label="t('company.public.field.products_services')" :error="fieldError('products_services')">
              <FormTextarea v-model="form.products_services" :maxlength="5000" :rows="3" />
            </FormField>
            <FormField v-for="(label, key) in additionalNarratives" :id="`company-narrative-${key}`" :key="key"
              :name="key" :label="t(label)" :error="fieldError(key)" :disabled="saving || !editable">
              <FormRichTextEditor v-model="form[key]" format="json" />
            </FormField>
          </UiRegion>
          <UiRegion class="ui-editor-grid" v-else-if="section.id === 'company-media-links'">
            <FormField v-for="(label, key) in lists" :id="`company-${key}`" :key="key" :name="key"
              :label="t('company.editor.onePerLine', undefined, { label: t(label) })" :error="fieldError(key)">
              <FormTextarea v-model="form[key]" :rows="3" />
            </FormField>
          </UiRegion>
          <template v-else>
            <UiRegion v-if="section.id === 'company-legal-details'" id="company-location" tabindex="-1" class="mb-4 space-y-2">
              <FormLocationSelect id="company_location" :label="geoText('registeredCountry')" :model-value="companyLocation" @update:model-value="selectLocation" />
              <UiText inherit v-for="key in locationKeys.filter((name) => fieldError(name))" :key="key" role="alert" class="text-sm text-danger">{{ fieldError(key)[0] }}</UiText>
              <UiText inherit v-if="!form.country_code && data?.profile?.country" class="text-sm text-secondary">{{ data.profile.country }}</UiText>
            </UiRegion>
            <UiText inherit v-if="section.id === 'company-contact'" class="mb-4 text-sm text-secondary">{{ t('company.editor.publicContactHelp') }}</UiText>
            <UiRegion class="ui-editor-grid">
              <FormField v-for="([label, type, limit], key) in section.fields" :id="`company-${key}`" :key="key" :name="key" :label="t(label)"
                :description="key === 'slug' ? t('company.editor.slugHelp') : undefined" :required="key === 'name'" :error="fieldError(key)">
                <FormIdentifierInput v-if="key === 'slug'" v-model="form.slug" :source="form.name" :maxlength="Number(limit)"
                  :pattern="creating ? '[a-z0-9]+(?:-[a-z0-9]+)*' : undefined" :readonly="!creating" />
                <FormPhoneInput v-else-if="type === 'tel'" v-model="form[key]" :maxlength="limit" />
                <FormTextarea v-else-if="type === 'textarea'" v-model="form[key]" :maxlength="limit" :rows="3" />
                <FormInput v-else v-model="form[key]" :type="type" :maxlength="limit" :minlength="key === 'name' ? 2 : undefined" v-bind="numericLimits[key]" />
              </FormField>
              <template v-if="section.id === 'company-details'">
                <FormField icon="statistics" id="company-size" name="company_size" :label="t('company.editor.field.size')" :error="fieldError('company_size')"
                  :description="!current('company_size') ? data?.profile?.size : undefined">
                  <EnumSelect v-model="form.company_size" :group="PublicEnumGroup.CompanySize" :empty-value="null" :placeholder="t('company.editor.selectSize')" />
                </FormField>
                <FormField id="company-industry" name="industry_id" :label="t('company.editor.field.industry')" :error="fieldError('industry_id')"
                  :description="!form.industry_id ? data?.profile?.industry : undefined">
                  <FormSelect searchable v-model="form.industry_id" :options="industryOptions" :empty-value="null" :placeholder="t('company.editor.selectIndustry')" />
                </FormField>
                <FormField id="company-languages" name="company_languages" :label="t('company.editor.companyLanguages')" :error="fieldError('company_languages')">
                  <FormMultiSelect v-model="form.company_languages" :options="languageOptions">
                    <template #option="{ option }"><UiFlagLabel :locale="option.value" :label="option.label" /></template>
                  </FormMultiSelect>
                </FormField>
                <UiText inherit v-if="industries.error.value || languages.error.value" role="alert" class="text-sm text-danger">{{ t('errors.actionFailed') }}</UiText>
              </template>
            </UiRegion>
          </template>
        </FormGroup>
      </UiRegion>
      <FormGroup v-if="management && editable" id="company-management" :class="panel" class="scroll-mt-20" tabindex="-1" :disabled="saving">
        <CompanyProfileManager v-model="management" :company="data" :errors="errors" :creating="creating" />
      </FormGroup>
      <UiRegion class="form-save-bar flex flex-wrap items-center justify-end gap-3">
        <OperationNotice :notice="notice" :problem="problem" />
        <UiButton :icon="creating ? 'add' : 'save'" v-if="editable" type="submit" :aria-haspopup="removed.length ? 'dialog' : undefined" :disabled="saving" :loading="saving" :loading-label="t('common.ui.loading')">
          {{ creating ? t('employer.ui.create-company') : t('employer.ui.save-company-profile') }}
        </UiButton>
      </UiRegion>
    </UiForm>
    <UiRegion as="section" layout="flow" v-if="editable" id="company-media-uploads" :class="panel" class="mt-5 scroll-mt-20" tabindex="-1">
      <UiHeading as="h2" class="text-section-heading text-strong">{{ t('company.editor.images') }}</UiHeading>
      <UiText inherit v-if="creating" class="text-sm text-secondary">{{ t('company.editor.saveForImages') }}</UiText>
      <CompanyMediaEditor v-else :key="data.id" :items="media" :company-id="data.id" :offices="data.offices ?? []" :departments="data.departments ?? []" :disabled="saving" @add="setMedia"
        @remove="setMedia($event, true)" />
    </UiRegion>
    <CompanyTeamProfile v-if="data?.my_team_profile" class="mt-5" :key="data.id" :company-id="data.id" :profile="data.my_team_profile" />
    <UiRegion v-if="data?.can_manage" id="company-documents" class="mt-5 scroll-mt-20" tabindex="-1">
      <CompanyDocuments :key="data.id" :company-id="data.id" />
    </UiRegion>
    <VerificationDocuments v-if="data?.can_manage" id="company-verification-documents" class="mt-5" tabindex="-1" :company-id="data.id" />
  </WorkspaceStatus>
  <UiConfirmDialog v-bind="confirmation" />
</template>
