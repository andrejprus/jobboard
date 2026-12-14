<script setup>
import * as apiRoutes from '@/generated/apiRoutes';

import UiGrid from '@/components/ui/UiGrid.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { computed, ref, watch } from 'vue';
import { loadReferencePage } from '@/api/references';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import {
    ApplicationMethod, CompanyContactKind, CompanyContactMethod, CompanyLanguageUsage, CompanyLocationType, CompanyProfileVisibility,
    CompanyType, HiringStageDurationUnit, InterviewType, JobScheduleType, JobWorkMode, SalaryPaymentFrequency, SalaryPeriod,
    SalaryReviewFrequency, SalaryTaxType, SalaryTransparency,
} from '@/generated/enums';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import FormGroup from '@/components/forms/FormGroup.vue';
import { fetchGeography } from '@/modules/geography/api';
import { geographicName } from '@/modules/geography/labels';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import CompanyManagerFields from './CompanyManagerFields.vue';
import CompanyManagerRows from './CompanyManagerRows.vue';
import {
    basicFields, benefitFields, careerFields, catalogKinds, certificationFields, compensationFields, contactFields, departmentFields,
    hiringFields, languageFields, legalFields, officeFields, privacyFields, settingsFields, socialFields, translationFields, workplaceFields,
} from './companyManagementFields';

const props = defineProps({ company: Object, errors: Object, creating: Boolean });
const model = defineModel({ type: Object, required: true });
const language = useLanguageStore();
const { text: t } = language;
const sections = [
    ['culture', 'team'], ['legal', 'security'], ['offices', 'map'], ['contacts', 'phone'], ['company_social_links', 'share'],
    ['catalog_selections', 'category'], ['workplace', 'calendar'], ['career', 'education'], ['compensation', 'currency'],
    ['departments', 'list-tree'], ['hiring_stages', 'interview'], ['certifications', 'certificate'], ['privacy', 'privacy'], ['translations', 'languages'], ['settings', 'settings'],
];
const localeOptions = computed(() => language.languages.map((record) => ({ value: record.code, label: record.native_name || record.name || record.code })));
const contentLocale = ref(null);
const stageLocale = ref(null);
const activeLocale = computed(() => contentLocale.value ?? language.current);
const countryChoices = ref([]);
const legalChoices = ref([]);
const remoteRegions = ref([]);
const needsReferences = ref(false);
const referenceError = ref(false);
const legalCountry = computed(() => model.value.profile.registration_country_id);
const defaultCity = computed(() => model.value.offices.filter((office) => office.id && office.is_active).map((office) => ({ value: office.id, label: office.name })));
const persistedParents = (field) => model.value[field].filter((row) => row.id && row.name).map(({ id, name }) => ({ value: id, label: name }));
const enums = {
    application_method: ApplicationMethod, company_contact_kind: CompanyContactKind, company_contact_method: CompanyContactMethod,
    company_language_usage: CompanyLanguageUsage, company_location_type: CompanyLocationType, company_profile_visibility: CompanyProfileVisibility,
    company_type: CompanyType, hiring_stage_duration_unit: HiringStageDurationUnit, interview_type: InterviewType, job_schedule_type: JobScheduleType,
    work_mode: JobWorkMode, salary_payment_frequency: SalaryPaymentFrequency, salary_period: SalaryPeriod,
    salary_review_frequency: SalaryReviewFrequency, salary_tax_type: SalaryTaxType, salary_transparency: SalaryTransparency,
};
const enumeration = (group) => Object.values(enums[group]).map((value) => ({ value, label: t(`enums.${group}.${value}.label`) }));
const workplaces = useReferenceOptions(() => needsReferences.value ? 'workplace_facilities' : null, { locale: () => language.current });
const platforms = useReferenceOptions(() => needsReferences.value ? 'social_platforms' : null, { locale: () => language.current });
const hiringTemplates = useReferenceOptions(() => needsReferences.value ? 'hiring_stage_templates' : null, { locale: () => language.current });
const certificationTypes = useReferenceOptions(() => needsReferences.value ? 'company_certification_types' : null, { locale: () => language.current });
const ownership = useReferenceOptions(() => needsReferences.value ? 'ownership_types' : null, { locale: () => language.current });
const employment = useReferenceOptions(() => needsReferences.value ? 'employment_types' : null, { locale: () => language.current, valueKey: 'code' });
const contractOptions = useReferenceOptions(() => needsReferences.value ? 'contract_types' : null, { locale: () => language.current, valueKey: 'code' });
const currencies = useReferenceOptions(() => needsReferences.value ? 'currencies' : null, { locale: () => language.current, valueKey: 'code' });
const catalogType = ref('benefits');
const existingSelections = computed(() => model.value.catalog_selections.filter((row) => row.kind === catalogType.value));
const selectionOptions = useReferenceOptions(() => needsReferences.value ? catalogType.value : null, { locale: () => language.current });
const currentReferences = computed(() => selectionOptions.options.value.map((row) => ({
    ...row, disabled: model.value.catalog_selections.some((selected) => selected.reference_id === row.value),
})));
const selectedReference = ref(null);
const translationFieldsForForm = Object.fromEntries(translationFields.map((field) => [field, field === 'tagline'
    ? ['text', 150] : ['textarea', field === 'short_description' ? 500 : field === 'description' ? 20000 : 10000]]));

watch([needsReferences, () => language.current], async ([enabled, locale], _, onCleanup) => {
    if (!enabled) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const options = [];
        for (let page = 1; page <= 6; page += 1) {
            const result = await fetchGeography(apiRoutes.geographyCountries(), { params: { locale, page, per_page: 50 }, signal: controller.signal });
            options.push(...(result.data ?? []).map((country) => ({ value: country.id, code: country.code, label: geographicName(country) })));
            if (page >= (result.meta?.last_page ?? 1)) break;
        }
        countryChoices.value = options;
    } catch {
        if (!controller.signal.aborted) referenceError.value = true;
    }
}, { immediate: true });

watch([needsReferences, legalCountry, () => language.current], async ([enabled, countryId, locale], _, onCleanup) => {
    legalChoices.value = [];
    if (!enabled || !countryId) return;
    const controller = new AbortController();
    onCleanup(() => controller.abort());
    try {
        const options = [];
        for (let page = 1; page <= 8; page += 1) {
            const { data } = await loadReferencePage('legal_forms', { params: { locale, per_page: 50, page }, signal: controller.signal });
            options.push(...(data.data ?? []).filter((entry) => entry.country_id === countryId).map((entry) => ({ value: entry.id, label: entry.name })));
            if (page >= (data.meta?.last_page ?? 1)) break;
        }
        legalChoices.value = options;
    } catch {
        if (!controller.signal.aborted) referenceError.value = true;
    }
});

watch([countryChoices, () => model.value.profile.workplace.remote_work_countries, () => language.current],
    async ([choices, selected, locale], _, onCleanup) => {
        remoteRegions.value = [];
        const countries = choices.filter((country) => selected?.includes(country.value));
        if (!countries.length) return;
        const controller = new AbortController();
        onCleanup(() => controller.abort());
        try {
            const results = await Promise.all(countries.map(async (country) => {
                const options = [];
                for (let page = 1; !controller.signal.aborted; page++) {
                    const result = await fetchGeography(apiRoutes.geographyRegions(country.code), {
                        params: { locale, per_page: 50, page }, signal: controller.signal,
                    });
                    options.push(...(result.data ?? []).map((region) => ({
                        value: region.id, label: geographicName(region), country_code: country.code,
                    })));
                    if (page >= (result.meta?.last_page ?? 1)) break;
                }
                return options;
            }));
            if (!controller.signal.aborted) remoteRegions.value = results.flat();
        } catch {
            if (!controller.signal.aborted) referenceError.value = true;
        }
    });
const ruleOptions = computed(() => ({
    certification_type_id: certificationTypes.options.value, document_id: props.company?.document_options ?? [],
    company_type: enumeration('company_type'), ownership_type_id: ownership.options.value,
    profile_visibility: enumeration('company_profile_visibility'),
    location_type: enumeration('company_location_type'),
    registration_country_id: countryChoices.value, legal_form_id: legalChoices.value,
    parent_company_id: props.company?.parent_company_options ?? [],
    work_modes: enumeration('work_mode'), employment_types: employment.options.value,
    remote_work_countries: countryChoices.value, remote_work_regions: remoteRegions.value,
    schedule_types: enumeration('job_schedule_type'),
    working_days: Array.from({ length: 7 }, (_, index) => ({
        value: index + 1,
        label: new Intl.DateTimeFormat(language.current, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, index + 1))),
    })),
    facility_ids: workplaces.options.value, platform_id: platforms.options.value,
    stage_type_id: hiringTemplates.options.value,
    kind: enumeration('company_contact_kind'), preferred_contact_method: enumeration('company_contact_method'),
    interview_type: enumeration('interview_type'), duration_unit: enumeration('hiring_stage_duration_unit'),
    salary_transparency_policy: enumeration('salary_transparency'), salary_review_frequency: enumeration('salary_review_frequency'),
    salary_payment_frequency: enumeration('salary_payment_frequency'), professional_development_period: enumeration('salary_period'),
    currency: currencies.options.value, professional_development_currency: currencies.options.value, frequency: enumeration('salary_period'),
    usage_context: enumeration('company_language_usage'),
    default_locale: localeOptions.value, default_currency: currencies.options.value, default_job_location: defaultCity.value,
    default_employment_type: employment.options.value.map(({ id, label }) => ({ value: id, label })),
    default_contract_type: contractOptions.options.value, default_work_mode: enumeration('work_mode'),
    default_salary_period: enumeration('salary_period'), default_salary_tax_type: enumeration('salary_tax_type'),
    default_application_method: enumeration('application_method'),
    default_recruitment_pipeline: props.company?.pipeline_options ?? [], default_recruiter: props.company?.member_options ?? [],
    manager_id: props.company?.member_options ?? [], location_id: defaultCity.value,
}));

const rows = computed(() => ({
    offices: { fields: officeFields, defaults: { location_type: 'branch', is_active: true, is_public: false } },
    departments: { fields: departmentFields, defaults: { is_active: true, is_public: false, sort_order: model.value.departments.length }, options: { parent_id: persistedParents('departments') } },
    certifications: { fields: certificationFields, defaults: { is_public: false, does_not_expire: false } },
    contacts: { fields: contactFields, defaults: { kind: 'general_email', is_public: false } },
    company_social_links: { fields: socialFields, defaults: { is_public: false, sort_order: model.value.company_social_links.length } },
    hiring_stages: { fields: hiringFields, defaults: { is_public: false, is_optional: false, sort_order: model.value.hiring_stages.length },
        options: { parent_id: persistedParents('hiring_stages') } },
}));
const groups = {
    workplace: workplaceFields, career: careerFields, compensation: compensationFields, settings: settingsFields,
};

function addCatalogSelection(referenceId) {
    if (!referenceId) return;
    model.value.catalog_selections.push({ reference_id: referenceId, kind: catalogType.value, details: {}, is_public: false });
    selectedReference.value = null;
}

function removeCatalogSelection(id) {
    model.value.catalog_selections = model.value.catalog_selections.filter((row) => row.reference_id !== id);
}

function changeTranslation(value) {
    model.value.profile.translations[activeLocale.value] = value;
}

function changeStageTranslation(row, value) {
    row.translations = { ...row.translations, [stageLocale.value]: value };
}
</script>

<template>
    <div class="ui-editor-form">
        <UiRegion as="section" v-if="company?.profile_completion" class="ui-section-flow rounded-lg bg-surface-muted p-4">
            <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="statistics" decorative />{{ t('company.manager.completion') }}</UiHeading>
            <UiProgress :value="company.profile_completion.percent" :label="t('company.manager.completion')" show-value />
            <p v-if="company.profile_completion.missing?.length" class="text-sm text-secondary">
                {{ t('company.manager.missing') }}
                {{ company.profile_completion.missing.map((field) => t({
                    name: 'auth.companyName', short_description: 'company.editor.summary', description: 'company.editor.field.description',
                    industry_id: 'company.editor.field.industry', logo: 'company.editor.field.logo',
                }[field] ?? `company.manager.field.${field}`)).join(' · ') }}
            </p>
            <p v-if="company.company_status" class="text-sm text-secondary">
                {{ t(`enums.company_status.${company.company_status}.label`) }}
            </p>
        </UiRegion>

        <UiRegion as="section" layout="flow" @focusin="needsReferences = true">
            <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="settings" decorative />{{ t('company.manager.title') }}</UiHeading>
            <UiGrid as="nav" :aria-label="t('company.manager.title')" :columns="4" :gap="2">
                <UiButton v-for="[section, icon] in sections" :key="section" :href="`#company-management-${section}`"
                    :icon="icon" variant="secondary" size="sm" @click="needsReferences = true">
                    {{ t(`company.manager.section.${section}`) }}
                </UiButton>
            </UiGrid>
            <p v-if="referenceError" role="alert" class="text-sm text-danger">{{ t('errors.actionFailed') }}</p>
        </UiRegion>

        <FormGroup v-for="[section, icon] in sections" :id="`company-management-${section}`" :key="section"
            class="ui-editor-group scroll-mt-20 space-y-4" :icon="icon" :legend="t(`company.manager.section.${section}`)"
            tabindex="-1" :disabled="creating && (section in rows || section === 'settings')"
            @focusin="needsReferences = true">
            <p v-if="creating && (section in rows || section === 'settings')" class="text-sm text-secondary">
                {{ t('company.editor.saveForImages') }}
            </p>
            <CompanyManagerFields v-else-if="section === 'culture'" v-model="model.profile" :fields="basicFields" :options="ruleOptions" :errors="errors" />
            <CompanyManagerFields v-else-if="section === 'legal'" v-model="model.profile" :fields="legalFields" :options="ruleOptions" :errors="errors" />
            <CompanyManagerRows v-else-if="section in rows" v-model="model[section]" :section="section" :fields="rows[section].fields"
                :options="{ ...ruleOptions, ...rows[section].options }" :defaults="rows[section].defaults" :errors="errors">
                <template v-if="section === 'hiring_stages'" #default="{ row, index }">
                    <FormField icon="languages" :id="`stage-locale-${index}`" :label="t('company.manager.language')">
                        <FormSelect searchable v-model="stageLocale" :options="localeOptions" :placeholder="t('company.manager.select')" />
                    </FormField>
                    <CompanyManagerFields v-if="stageLocale" :model-value="row.translations?.[stageLocale] ?? {}" :fields="{ name: ['text', 180], description: ['textarea', 3000] }"
                        :errors="errors" :prefix="`hiring_stages.${index}.translations.${stageLocale}.`" @update:model-value="changeStageTranslation(row, $event)" />
                </template>
                <template v-else-if="section === 'certifications'" #default="{ row }">
                    <p class="text-sm text-secondary">
                        {{ t(`enums.company_verification_status.${company?.certifications?.find(({ id }) => id === row.id)?.verification_status ?? 'unverified'}.label`) }}
                    </p>
                </template>
            </CompanyManagerRows>
            <template v-else-if="section === 'catalog_selections'">
                <UiRegion class="ui-editor-grid">
                    <FormField icon="category" id="company-catalog-kind" :label="t('company.manager.section.catalog_selections')">
                        <FormSelect searchable v-model="catalogType" :options="catalogKinds.map((value) => ({ value, label: t(`company.manager.catalog.${value}`) }))" />
                    </FormField>
                    <FormField icon="companies" id="company-catalog-reference" :label="t('company.manager.add')">
                        <FormSelect searchable v-model="selectedReference" :options="currentReferences"
                            :options-loading="selectionOptions.loading.value" :options-failed="Boolean(selectionOptions.error.value)" @retry="selectionOptions.reload" :placeholder="t('company.manager.select')"
                            @update:model-value="addCatalogSelection" />
                    </FormField>
                </UiRegion>
                <UiRegion as="section" v-for="row in existingSelections" :key="row.reference_id" class="space-y-3 rounded-lg bg-surface-muted p-3">
                    <header class="ui-split">
                        <UiHeading as="h3" size="sm">{{ currentReferences.find((entry) => entry.value === row.reference_id)?.label ?? row.reference_id }}</UiHeading>
                        <UiButton variant="secondary" icon="delete" size="sm" @click="removeCatalogSelection(row.reference_id)">{{ t('common.ui.remove') }}</UiButton>
                    </header>
                    <FormCheckbox icon="view" v-model="row.is_public" :label="t('company.manager.field.is_public')" />
                    <CompanyManagerFields v-if="catalogType === 'benefits' || catalogType === 'languages'" v-model="row.details"
                        :fields="catalogType === 'benefits' ? benefitFields : languageFields" :options="ruleOptions" :errors="errors"
                        :prefix="`catalog_selections.${model.catalog_selections.indexOf(row)}.details.`" />
                </UiRegion>
            </template>
            <template v-else-if="section === 'privacy'">
                <CompanyManagerFields v-model="model.profile" :fields="{ profile_visibility: ['select'] }" :options="ruleOptions" :errors="errors" />
                <CompanyManagerFields v-model="model.profile.privacy" :fields="Object.fromEntries(privacyFields.map((key) => [key, ['checkbox']]))"
                    :errors="errors" prefix="privacy." />
            </template>
            <template v-else-if="section === 'translations'">
                <FormField icon="languages" id="company-content-language" :label="t('company.manager.language')">
                    <FormSelect searchable v-model="contentLocale" :options="localeOptions" :placeholder="t('company.manager.select')" />
                </FormField>
                <CompanyManagerFields :model-value="model.profile.translations[activeLocale] ?? {}" :fields="translationFieldsForForm"
                    :errors="errors" :prefix="`translations.${activeLocale}.`" @update:model-value="changeTranslation" />
            </template>
            <template v-else-if="section in groups">
                <CompanyManagerFields v-if="section === 'workplace'" v-model="model.profile" :fields="{ work_modes: ['multi'], employment_types: ['multi'] }"
                    :options="ruleOptions" :errors="errors" />
                <CompanyManagerFields v-model="model.profile[section]" :fields="groups[section]" :options="ruleOptions" :errors="errors" :prefix="`${section}.`" />
                <section v-if="section === 'settings'" class="grid gap-3">
                    <div v-for="type in ['notification_preferences', 'application_notification_preferences', 'candidate_message_preferences']" :key="type">
                        <UiHeading as="h3" size="sm">{{ t(`company.manager.field.${type}`) }}</UiHeading>
                        <CompanyManagerFields v-model="model.profile.settings[type]" :fields="{ email: ['checkbox'], platform: ['checkbox'] }"
                            :errors="errors" :prefix="`settings.${type}.`" />
                    </div>
                </section>
            </template>
            <p v-if="errors?.[section]?.[0]" role="alert" class="text-sm text-danger">{{ errors[section][0] }}</p>
        </FormGroup>

        <UiRegion as="section" v-if="company?.profile_history?.length" layout="flow">
            <UiHeading as="h2" class="ui-editor-heading"><UiIcon name="calendar" decorative />{{ t('company.manager.history') }}</UiHeading>
            <ol class="grid gap-2 text-sm text-secondary">
                <li v-for="entry in company.profile_history" :key="entry.id">
                    <time :datetime="entry.created_at">{{ formatDate(entry.created_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current) }}</time>
                </li>
            </ol>
        </UiRegion>
    </div>
</template>
