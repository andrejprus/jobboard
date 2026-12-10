<script setup lang="ts">
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { computed } from 'vue';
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

const props = defineProps<{
    job: Pick<PublicJob, 'form' | 'description' | 'city' | 'country' | 'location' | 'skills'>;
    references?: Record<string, { code: string; name: string }[]>;
}>();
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
const lists = computed(() => [
    { id: 'responsibilities', title: 'jobs.detail.responsibilities', items: strings(form.value?.responsibilities) },
    { id: 'requirements', title: 'jobs.detail.requirements', items: strings(form.value?.requirements) },
    { id: 'preferred', title: 'jobs.detail.preferred', items: strings(form.value?.preferred_qualifications) },
    { id: 'certificates', title: 'jobs.detail.certificates', items: strings(form.value?.certificates) },
].filter(({ items }) => items.length));

const skills = computed(() => {
    const required = new Set((form.value?.required_skill_ids ?? []).map(Number));
    const preferred = new Set((form.value?.preferred_skill_ids ?? []).map(Number));
    const all = props.job.skills ?? [];
    return [
        { key: 'jobForm.ui.required-skills', values: all.filter((skill) => required.has(skill.id)) },
        { key: 'jobForm.ui.preferred-skills', values: all.filter((skill) => preferred.has(skill.id) && !required.has(skill.id)) },
        { key: null, values: all.filter((skill) => !required.has(skill.id) && !preferred.has(skill.id)) },
    ].filter(({ values }) => values.length);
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
    place.city_name ? [{ id: place.city_id, label: jobPlace({ form: { location: place } }, locale()) }] : []));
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
</script>

<template>
    <div class="job-detail-narrative">
        <section v-if="richTextPlain(description).trim() || summary" class="job-detail-section" aria-labelledby="job-description">
            <UiHeading as="h2" id="job-description">{{ t('jobs.ui.job-description-2') }}</UiHeading>
            <p v-if="summary" class="wrap-anywhere text-secondary">{{ summary }}</p>
            <RichTextContent v-if="richTextPlain(description).trim()" :value="description" class="text-secondary" data-test="description" />
        </section>

        <section v-for="group in lists" :key="group.id" class="job-detail-section" :aria-labelledby="'job-' + group.id">
            <UiHeading as="h2" :id="'job-' + group.id">{{ t(group.title) }}</UiHeading>
            <ul class="list-disc space-y-1 ps-5 text-secondary">
                <li v-for="item in group.items" :key="item" class="wrap-anywhere">{{ item }}</li>
            </ul>
        </section>

        <section v-if="skills.length" class="job-detail-section" aria-labelledby="job-skills">
            <UiHeading as="h2" id="job-skills">{{ t('common.ui.skills') }}</UiHeading>
            <div v-for="group in skills" :key="group.key ?? 'skills'" class="space-y-2">
                <UiHeading v-if="group.key" as="h3">{{ t(group.key) }}</UiHeading>
                <ul role="list" class="flex flex-wrap gap-2">
                    <li v-for="skill in group.values" :key="skill.id"><UiBadge variant="info">{{ skill.name }}</UiBadge></li>
                </ul>
            </div>
        </section>

        <section v-if="education" class="job-detail-section" aria-labelledby="job-education">
            <UiHeading as="h2" id="job-education">{{ t('jobForm.ui.education-level') }}</UiHeading>
            <p class="wrap-anywhere text-secondary">{{ education }}</p>
        </section>

        <section v-if="languages.length" class="job-detail-section" aria-labelledby="job-language-requirements">
            <UiHeading as="h2" id="job-language-requirements">{{ t('candidate.records.section.languages') }}</UiHeading>
            <ul role="list" class="space-y-2">
                <li v-for="entry in languages" :key="entry.code" class="flex flex-wrap items-center gap-2 text-secondary">
                    <span class="wrap-anywhere">{{ entry.name }}</span>
                    <UiBadge v-if="entry.level">{{ entry.level }}</UiBadge>
                    <UiBadge v-if="entry.required" variant="info">{{ t('jobForm.ui.required-language') }}</UiBadge>
                </li>
            </ul>
        </section>

        <section v-if="conditionRows.length" class="job-detail-section" aria-labelledby="job-conditions">
            <UiHeading as="h2" id="job-conditions">{{ t('jobs.detail.workConditions') }}</UiHeading>
            <UiDescriptionList :items="conditionRows" />
        </section>

        <section v-if="benefits.length" class="job-detail-section" data-test="job-benefits" aria-labelledby="job-benefits">
            <UiHeading as="h2" id="job-benefits">{{ t('company.public.field.benefits') }}</UiHeading>
            <ul class="list-disc space-y-1 ps-5 text-secondary">
                <li v-for="benefit in benefits" :key="benefit" class="wrap-anywhere">{{ benefit }}</li>
            </ul>
        </section>

        <section v-if="schedule || scheduleRows.length" class="job-detail-section" aria-labelledby="job-schedule">
            <UiHeading as="h2" id="job-schedule">{{ t('jobForm.ui.work-schedule') }}</UiHeading>
            <p v-if="schedule" class="wrap-anywhere whitespace-pre-line text-secondary">{{ schedule }}</p>
            <UiDescriptionList :items="scheduleRows" />
        </section>

        <section v-if="format" class="job-detail-section" aria-labelledby="job-work-format">
            <UiHeading as="h2" id="job-work-format">{{ t('jobForm.ui.work-format') }}</UiHeading>
            <p class="text-secondary">{{ format }}</p>
        </section>

        <section v-if="places || additionalPlaces.length || remoteCountries.length || relocation || visaSponsorship || address || postalCode"
            class="job-detail-section" aria-labelledby="job-location">
            <UiHeading as="h2" id="job-location">{{ t('jobs.detail.workplace') }}</UiHeading>
            <p v-if="places" class="wrap-anywhere text-secondary">{{ places }}</p>
            <p v-if="address" class="wrap-anywhere text-secondary">{{ address }}</p>
            <div v-if="additionalPlaces.length" class="grid gap-1">
                <UiHeading as="h3" size="sm">{{ t('jobForm.location.additional') }}</UiHeading>
                <ul class="list-disc space-y-1 ps-5 text-secondary">
                    <li v-for="place in additionalPlaces" :key="place.id" class="wrap-anywhere">{{ place.label }}</li>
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

        <section v-if="richTextPlain(process).trim()" class="job-detail-section" data-test="job-hiring-process" aria-labelledby="job-hiring-process">
            <UiHeading as="h2" id="job-hiring-process">{{ t('editor.hiringProcess') }}</UiHeading>
            <RichTextContent :value="process" class="text-secondary" />
        </section>
        <section v-if="contactName || contactEmail || contactPhone" class="job-detail-section" aria-labelledby="job-contacts">
            <UiHeading as="h2" id="job-contacts">{{ t('jobs.detail.contacts') }}</UiHeading>
            <p v-if="contactName" class="wrap-anywhere text-secondary">{{ contactName }}</p>
            <a v-if="contactEmail" :href="'mailto:' + encodeURIComponent(contactEmail)" class="wrap-anywhere text-primary underline">{{ contactEmail }}</a>
            <a v-if="/^\+?\d{5,15}$/u.test(contactNumber)" :href="'tel:' + contactNumber" class="wrap-anywhere text-primary underline">{{ contactPhone }}</a>
            <p v-else-if="contactPhone" class="wrap-anywhere text-secondary">{{ contactPhone }}</p>
        </section>
    </div>
</template>
