<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, useTemplateRef } from 'vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiDescriptionList from '@/components/data-display/UiDescriptionList.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useReferenceOptions } from '@/components/forms/formCatalog';
import { richTextPlain } from '@/components/forms/richTextContent';
import { formatDate, formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PublicJob } from '@/types/openapi.generated';
import { asJobRecord, displayName, jobPlace, workFormatKey } from '@/modules/jobs/utils/jobPresentation';
import { formatApplicationDeadline } from '@/modules/jobs/utils/jobDates';
import defaultSectionOrder from '../../../../database/data/pages/job-details.json';

const props = defineProps<{
    job: Pick<PublicJob, 'form' | 'description' | 'city' | 'country' | 'location' | 'skills'>;
    references?: Record<string, { code: string; name: string }[]>;
    sectionOrder?: readonly string[];
    showSectionNavigation?: boolean;
    companySectionTitle?: string;
}>();
const narrative = useTemplateRef('narrative');
const language = useLanguageStore();
const { text: t } = language;
const form = computed(() => props.job.form);
const locale = () => language.current;
const textOf = (value: unknown) => typeof value === 'string' ? value.trim() : typeof value === 'number' ? String(value) : '';
const isEnabled = (value: unknown) => value === true || value === 1 || value === '1';
const strings = (list: unknown[] | undefined) => [...new Set((list ?? []).map(textOf).filter(Boolean))];

const benefitCodes = computed(() => form.value?.benefit_codes ?? []);
const benefitOptions = useReferenceOptions(() => !props.references && benefitCodes.value.length ? 'benefits' : null, { locale, valueKey: 'code' });
const educationOptions = useReferenceOptions(() => !props.references && form.value?.education_level ? 'education_levels' : null, { locale, valueKey: 'code' });
const experienceOptions = useReferenceOptions(() => !props.references && form.value?.career_level ? 'experience_levels' : null, { locale, valueKey: 'code' });
const conditions = computed(() => asJobRecord(form.value?.conditions));
const contractOptions = useReferenceOptions(() => !props.references && conditions.value.contract_type ? 'contract_types' : null, { locale, valueKey: 'code' });
const catalogLabel = (kind: string, value: unknown, source: typeof contractOptions) => (
    props.references?.[kind]?.find((row) => row.code === value)?.name
    ?? source.options.value.find((row) => row.value === value)?.label ?? textOf(value)
);
const education = computed(() => catalogLabel('education_levels', form.value?.education_level, educationOptions));
const experience = computed(() => catalogLabel('experience_levels', form.value?.career_level, experienceOptions));
const benefits = computed(() => [...new Set([
    ...benefitCodes.value.map((code) => catalogLabel('benefits', code, benefitOptions)), ...strings(form.value?.benefits),
])]);
const description = computed(() => {
    const formatted = form.value?.description;
    return formatted && !Array.isArray(formatted) && richTextPlain(formatted).trim() ? formatted : props.job.description ?? '';
});
const process = computed(() => {
    const formatted = form.value?.hiring_process_document;
    return formatted && richTextPlain(formatted).trim() ? formatted : form.value?.hiring_process ?? '';
});
const summary = computed(() => {
    const text = form.value?.summary?.trim() ?? '';
    return text === richTextPlain(description.value).trim() ? '' : text;
});
const lists = computed<Partial<Record<string, { title: string; items: string[] }>>>(() => ({
    responsibilities: { title: 'jobs.detail.responsibilities', items: strings(form.value?.responsibilities) },
    requirements: { title: 'jobs.detail.requirements', items: strings(form.value?.requirements) },
    preferred: { title: 'jobs.detail.preferred', items: strings(form.value?.preferred_qualifications) },
}));

type Qualification = { id: number; name: string };
function groups(all: readonly Qualification[], mandatory: readonly unknown[], optional: readonly unknown[], labels: [string, string]) {
    const required = new Set(mandatory.map(Number));
    const preferred = new Set(optional.map(Number));
    return [
        { key: labels[0], values: all.filter(({ id }) => required.has(id)) },
        { key: labels[1], values: all.filter(({ id }) => preferred.has(id) && !required.has(id)) },
        { key: null, values: all.filter(({ id }) => !required.has(id) && !preferred.has(id)) },
    ].filter(({ values }) => values.length);
}

const skills = computed(() => groups(props.job.skills ?? [], form.value?.required_skill_ids ?? [],
    form.value?.preferred_skill_ids ?? [], ['jobForm.ui.required-skills', 'jobForm.ui.preferred-skills']));
const certificates = computed(() => groups(form.value?.certifications ?? [], form.value?.required_certification_ids ?? [],
    form.value?.preferred_certification_ids ?? [], ['jobForm.taxonomy.requiredCertifications', 'jobForm.taxonomy.preferredCertifications']));
const otherCertificates = computed(() => {
    const displayed = new Set(form.value?.certifications?.map(({ name }) => name));
    return strings(form.value?.certificates).filter((name) => !displayed.has(name));
});
const languages = computed(() => (form.value?.languages ?? []).map(asJobRecord).flatMap((record) => {
    const code = textOf(record.language);
    const level = textOf(record.level);
    return code ? [{
        code,
        name: displayName(locale(), 'language', code),
        level: level === 'native' ? t('jobs.detail.nativeLanguage') : level,
        required: isEnabled(record.required),
    }] : [];
}));
const location = computed(() => asJobRecord(form.value?.location));
const places = computed(() => jobPlace(props.job, locale()));
const additionalPlaces = computed(() => (form.value?.additional_locations ?? []).flatMap(place =>
    place.city_name ? [{ id: place.city_id, country: place.country, label: jobPlace({ form: { location: place } }, locale()) }] : []));
const address = computed(() => textOf(location.value.address));
const postalCode = computed(() => textOf(location.value.postal_code));
const relocation = computed(() => isEnabled(location.value.relocation));
const visaSponsorship = computed(() => isEnabled(location.value.visa_sponsorship));
const remoteCountries = computed(() => Array.isArray(location.value.remote_countries)
    ? strings(location.value.remote_countries).map((code) => ({ code, name: displayName(locale(), 'region', code) })) : []);
const format = computed(() => {
    const key = workFormatKey(form.value?.work_format);
    return key ? t(key) : '';
});
const probation = computed(() => {
    const unit = textOf(conditions.value.probation_period_unit);
    const amount = conditions.value.probation_period;
    return unit && amount != null ? [formatNumber(amount, {}, locale()), t('jobForm.choice.' + unit)].join(' ') : '';
});
const conditionRows = computed(() => [
    { key: 'jobForm.ui.contract-type', value: catalogLabel('contract_types', conditions.value.contract_type, contractOptions) },
    { key: 'jobForm.ui.career-level', value: experience.value },
    { key: 'jobForm.ui.minimum-experience-in-years', value: formatNumber(form.value?.experience_min, {}, locale()) },
    { key: 'jobForm.ui.maximum-experience-in-years', value: formatNumber(form.value?.experience_max, {}, locale()) },
    { key: 'jobs.detail.startsOn', value: formatDate(textOf(conditions.value.starts_on), { dateStyle: 'medium' }, locale()) },
    { key: 'jobForm.ui.application-deadline', value: formatApplicationDeadline(textOf(conditions.value.application_deadline), locale()) },
    { key: probation.value ? 'jobForm.fields.probation' : 'jobForm.ui.probation-in-months', value: probation.value || textOf(conditions.value.probation_months) },
    { key: 'jobForm.fields.businessTravel', value: isEnabled(conditions.value.business_travel_required) ? t('jobs.ui.yes') : '' },
    { key: 'jobForm.ui.travel-requirement', value: textOf(conditions.value.travel_percent) },
].filter((row) => row.value).map((row) => ({ ...row, label: t(row.key) })));
const scheduleRows = computed(() => {
    const scheduleType = textOf(conditions.value.schedule_type);
    return [
        { key: 'jobForm.fields.scheduleType', value: scheduleType ? t('jobForm.choice.' + scheduleType) : '' },
        { key: 'jobs.detail.weeklyHours', value: conditions.value.weekly_hours == null ? '' : formatNumber(conditions.value.weekly_hours, {}, locale()) },
    ].filter((row) => row.value).map((row) => ({ ...row, label: t(row.key) }));
});
const schedule = computed(() => textOf(conditions.value.schedule));
const contact = computed(() => asJobRecord(form.value?.contact));
const contactName = computed(() => textOf(contact.value.name));
const contactEmail = computed(() => textOf(contact.value.email));
const contactPhone = computed(() => textOf(contact.value.phone));
const contactNumber = computed(() => contactPhone.value.replace(/[^+\d]/g, ''));
const locationRows = computed(() => [
    { key: 'remoteCountries', label: t('jobForm.location.remoteCountries'), value: remoteCountries.value.map(({ name }) => name).join(', ') },
    { key: 'postalCode', label: t('jobs.detail.postalCode'), value: postalCode.value },
].filter((row) => row.value));

const hasDescription = computed(() => Boolean(summary.value || richTextPlain(description.value).trim()));
const otherSections = computed<Record<string, { id: string; label: string; visible: boolean }>>(() => ({
    certificates: { id: 'job-certificates', label: t('jobs.detail.certificates'), visible: Boolean(certificates.value.length || otherCertificates.value.length) },
    skills: { id: 'job-skills', label: t('common.ui.skills'), visible: Boolean(skills.value.length) },
    education: { id: 'job-education', label: t('jobForm.ui.education-level'), visible: Boolean(education.value) },
    languages: { id: 'job-language-requirements', label: t('candidate.records.section.languages'), visible: Boolean(languages.value.length) },
    conditions: { id: 'job-conditions', label: t('jobs.detail.workConditions'), visible: Boolean(conditionRows.value.length) },
    benefits: { id: 'job-benefits', label: t('company.public.field.benefits'), visible: Boolean(benefits.value.length) },
    schedule: { id: 'job-schedule', label: t('jobForm.ui.work-schedule'), visible: Boolean(schedule.value || scheduleRows.value.length) },
    'work-format': { id: 'job-work-format', label: t('jobForm.ui.work-format'), visible: Boolean(format.value) },
    location: {
        id: 'job-location', label: t('jobs.detail.workplace'),
        visible: Boolean(places.value || additionalPlaces.value.length || remoteCountries.value.length
            || relocation.value || visaSponsorship.value || address.value || postalCode.value),
    },
    'hiring-process': { id: 'job-hiring-process', label: t('editor.hiringProcess'), visible: Boolean(richTextPlain(process.value).trim()) },
    contacts: { id: 'job-contacts', label: t('jobs.detail.contacts'), visible: Boolean(contactName.value || contactEmail.value || contactPhone.value) },
    company: { id: 'job-company', label: props.companySectionTitle ?? '', visible: Boolean(props.companySectionTitle) },
}));
type NarrativeSection = { key: string; id: string; label: string; list?: { items: string[] } };
const orderedSections = computed(() => (props.sectionOrder ?? defaultSectionOrder).flatMap<NarrativeSection>((key) => {
    const list = lists.value[key];
    if (list) return list.items.length ? [{ key, id: 'job-' + key, label: t(list.title), list }] : [];
    const section = otherSections.value[key];
    return section?.visible ? [{ key, id: section.id, label: section.label, list: undefined }] : [];
}));
const sectionLinks = computed(() => [
    ...(hasDescription.value ? [{ id: 'job-description', label: t('jobs.ui.job-description-2') }] : []),
    ...orderedSections.value,
]);

function focusSection(id: string) {
    const target = document.getElementById(id);
    if (!target || !narrative.value?.contains(target)) return;
    target.focus({ preventScroll: true });
    target.scrollIntoView({ block: 'start' });
}
</script>

<template>
    <div ref="narrative" class="job-detail-narrative">
        <nav v-if="showSectionNavigation && sectionLinks.length > 1" class="job-detail-contents" :aria-label="t('components.tabs.label')" data-test="job-detail-contents">
            <ul role="list" class="flex flex-wrap gap-1">
                <li v-for="{ id, label } in sectionLinks" :key="id" class="min-w-0">
                    <UiLink purpose="reference" :href="'#' + id" variant="plain" class="job-detail-contents-link" @click.prevent="focusSection(id)">{{ label }}</UiLink>
                </li>
            </ul>
        </nav>
        <section v-if="hasDescription" class="job-detail-section" aria-labelledby="job-description">
            <UiHeading as="h2" id="job-description" tabindex="-1">{{ t('jobs.ui.job-description-2') }}</UiHeading>
            <p v-if="summary" class="wrap-anywhere text-secondary">{{ summary }}</p>
            <RichTextContent v-if="richTextPlain(description).trim()" :value="description" class="text-secondary" data-test="description" />
        </section>

        <template v-for="{ key, id, label, list } in orderedSections" :key="key">
            <section v-if="list" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <ul class="list-disc space-y-1 ps-5 text-secondary">
                    <li v-for="item in list.items" :key="item" class="wrap-anywhere">{{ item }}</li>
                </ul>
            </section>

            <section v-else-if="key === 'skills' || key === 'certificates'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <div v-for="group in (key === 'skills' ? skills : certificates)" :key="group.key ?? key" class="space-y-2">
                    <UiHeading v-if="group.key" as="h3">{{ t(group.key) }}</UiHeading>
                    <ul role="list" class="flex flex-wrap gap-2">
                        <li v-for="skill in group.values" :key="skill.id"><UiBadge variant="info">{{ skill.name }}</UiBadge></li>
                    </ul>
                </div>
                <ul v-if="key === 'certificates' && otherCertificates.length" class="list-disc space-y-1 ps-5 text-secondary">
                    <li v-for="item in otherCertificates" :key="item" class="wrap-anywhere">{{ item }}</li>
                </ul>
            </section>

            <section v-else-if="key === 'education'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <p class="wrap-anywhere text-secondary">{{ education }}</p>
            </section>

            <section v-else-if="key === 'languages'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <ul role="list" class="space-y-2">
                    <li v-for="entry in languages" :key="entry.code" class="flex flex-wrap items-center gap-2 text-secondary">
                        <UiCountryFlag :locale="entry.code" />
                        <span class="wrap-anywhere">{{ entry.name }}</span>
                        <UiBadge v-if="entry.level">{{ entry.level }}</UiBadge>
                        <UiBadge v-if="entry.required" variant="info">{{ t('jobForm.ui.required-language') }}</UiBadge>
                    </li>
                </ul>
            </section>

            <section v-else-if="key === 'conditions'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <UiDescriptionList :items="conditionRows" />
            </section>

            <section v-else-if="key === 'benefits'" class="job-detail-section" data-test="job-benefits" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <ul class="list-disc space-y-1 ps-5 text-secondary">
                    <li v-for="benefit in benefits" :key="benefit" class="wrap-anywhere">{{ benefit }}</li>
                </ul>
            </section>

            <section v-else-if="key === 'schedule'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <p v-if="schedule" class="wrap-anywhere whitespace-pre-line text-secondary">{{ schedule }}</p>
                <UiDescriptionList :items="scheduleRows" />
            </section>

            <section v-else-if="key === 'work-format'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <p class="text-secondary">{{ format }}</p>
            </section>

            <section v-else-if="key === 'location'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <p v-if="places" class="wrap-anywhere text-secondary"><UiFlagLabel :code="textOf(location.country) || job.country" :label="places" /></p>
                <p v-if="address" class="wrap-anywhere text-secondary">{{ address }}</p>
                <div v-if="additionalPlaces.length" class="grid gap-1">
                    <UiHeading as="h3" size="sm">{{ t('jobForm.location.additional') }}</UiHeading>
                    <ul class="list-disc space-y-1 ps-5 text-secondary">
                        <li v-for="place in additionalPlaces" :key="place.id" class="wrap-anywhere"><UiFlagLabel :code="place.country" :label="place.label" /></li>
                    </ul>
                </div>
                <UiDescriptionList :items="locationRows">
                    <template #value="{ item }">
                        <ul v-if="item.key === 'remoteCountries'" class="flex flex-wrap gap-x-3 gap-y-1">
                            <li v-for="country in remoteCountries" :key="country.code" class="inline-flex items-center gap-2">
                                <UiCountryFlag :code="country.code" />{{ country.name }}
                            </li>
                        </ul>
                        <template v-else>{{ item.value }}</template>
                    </template>
                </UiDescriptionList>
                <ul v-if="relocation || visaSponsorship" class="list-disc space-y-1 ps-5 text-secondary">
                    <li v-if="relocation">{{ t('jobForm.ui.relocation-assistance') }}</li>
                    <li v-if="visaSponsorship">{{ t('jobForm.ui.visa-sponsorship') }}</li>
                </ul>
            </section>

            <section v-else-if="key === 'hiring-process'" class="job-detail-section" data-test="job-hiring-process" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <RichTextContent :value="process" class="text-secondary" />
            </section>
            <section v-else-if="key === 'contacts'" class="job-detail-section" :aria-labelledby="id">
                <UiHeading as="h2" :id="id" tabindex="-1">{{ label }}</UiHeading>
                <p v-if="contactName" class="wrap-anywhere text-secondary">{{ contactName }}</p>
                <UiLink v-if="contactEmail" purpose="text" :href="'mailto:' + encodeURIComponent(contactEmail)" class="wrap-anywhere text-primary underline">{{ contactEmail }}</UiLink>
                <UiLink purpose="text" v-if="/^\+?\d{5,15}$/u.test(contactNumber)" :href="'tel:' + contactNumber" class="wrap-anywhere text-primary underline">{{ contactPhone }}</UiLink>
                <p v-else-if="contactPhone" class="wrap-anywhere text-secondary">{{ contactPhone }}</p>
            </section>
            <slot v-else-if="key === 'company'" name="company" />
        </template>
    </div>
</template>
