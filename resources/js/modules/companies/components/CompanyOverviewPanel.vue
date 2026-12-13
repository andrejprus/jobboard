<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { fieldIcon } from '@/components/forms/fieldIcons';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import JobList from '@/components/jobs/JobList.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import CompanyCatalogPanel from './public/CompanyCatalogPanel.vue';
import CompanyCertificationsPanel from './public/CompanyCertificationsPanel.vue';
import CompanyWorkPolicies from './public/CompanyWorkPolicies.vue';

const props = defineProps({ company: Object });
const language = useLanguageStore();
const label = (key) => language.text(`company.public.${key}`);
const profile = computed(() => props.company?.profile ?? {});
const published = computed(() => props.company?.sections ?? {});
const catalog = computed(() => published.value.catalog ?? {});
const featuredOpenings = computed(() => (props.company?.jobs ?? []).slice(0, 2));
const hasIntroduction = computed(() => Boolean(props.company?.description || profile.value.products_services));
const localizedLanguages = computed(() => {
    const labels = new Intl.DisplayNames([language.current], { type: 'language' });
    const rows = new Map((published.value.working_languages ?? []).map((row) => [row.code, row]));
    for (const code of profile.value.company_languages ?? []) {
        if (rows.has(code)) continue;
        try {
            rows.set(code, { code, label: labels.of(code) ?? code });
        } catch {
            rows.set(code, { code, label: code });
        }
    }
    return [...rows.values()].sort((first, second) => Number(Boolean(second.is_primary)) - Number(Boolean(first.is_primary)));
});
const overviewFacts = computed(() => [
    { key: 'company.editor.field.employee_count', value: profile.value.employee_count == null ? null : formatNumber(profile.value.employee_count, {}, language.current) },
    { key: 'company.editor.field.founded_year', value: profile.value.founded_year },
    { key: 'company.directory.field.company_type', value: profile.value.company_type && language.text('enums.company_type.' + profile.value.company_type + '.label') },
    { key: 'company.directory.field.ownership_type_id', value: profile.value.ownership_type },
].filter(({ value }) => value != null && value !== ''));
const hasOverviewDetails = computed(() => Boolean(overviewFacts.value.length || localizedLanguages.value.length || published.value.work_modes?.length));
</script>

<template>
    <section class="grid min-w-0 gap-5 py-4">
      <div v-if="hasIntroduction || hasOverviewDetails"
        class="grid min-w-0 items-start gap-4 sm:gap-6" :class="{ 'lg:grid-cols-3': hasIntroduction && hasOverviewDetails }">
        <UiCard variant="surface" v-if="hasIntroduction" class="ui-section-flow p-4 sm:p-6"
          :class="{ 'lg:col-span-2': hasOverviewDetails }">
          <UiHeading as="h2" size="md">{{ label('about') }}</UiHeading>
          <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="wrap-anywhere text-secondary" />
          <p v-else class="whitespace-pre-line wrap-anywhere text-secondary">{{ profile.products_services }}</p>
        </UiCard>
        <UiCard variant="surface" v-if="hasOverviewDetails" class="ui-section-flow p-4 sm:p-6">
          <UiHeading as="h2" size="md">{{ label('overview') }}</UiHeading>
          <dl class="divide-y divide-subtle text-sm">
            <div v-for="fact in overviewFacts" :key="fact.key" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
              <dt class="text-secondary"><UiIcon :name="fieldIcon(fact.key)" class="me-1" decorative /> {{ language.text(fact.key) }}</dt>
              <dd class="font-semibold text-strong">{{ fact.value }}</dd>
            </div>
            <UiDescriptionItem v-if="published.work_modes?.length" class="space-y-2 py-2" icon="jobs" :label="label('workEnvironment')" term-class="text-secondary" value-class="font-semibold">
                {{ published.work_modes.map((mode) => language.text('enums.work_mode.' + mode + '.label')).join(' · ') }}
            </UiDescriptionItem>
            <UiDescriptionItem v-if="localizedLanguages.length" class="space-y-2 py-2" icon="languages" :label="language.text('company.editor.companyLanguages')" term-class="text-secondary" value-class="flex flex-wrap gap-x-3 gap-y-1 font-semibold text-strong">
                <div v-for="item in localizedLanguages" :key="item.code" class="space-y-1">
                  <UiFlagLabel :locale="item.code" :label="item.label" />
                  <p v-if="item.usage_context" class="text-sm text-secondary">
                    {{ language.text('enums.company_language_usage.' + item.usage_context + '.label') }}
                  </p>
                  <p v-if="item.description" class="text-sm text-secondary wrap-anywhere">{{ item.description }}</p>
                </div>
            </UiDescriptionItem>
          </dl>
        </UiCard>
      </div>
      <CompanyWorkPolicies :sections="published" />
      <CompanyCertificationsPanel v-if="published.certifications?.length" :certifications="published.certifications" />
      <CompanyCatalogPanel v-if="catalog.business_models?.length" :heading="language.text('company.directory.field.business_model_ids')"
        :entries="catalog.business_models" icon="companies" />
      <section v-if="company.job_directions?.length" class="ui-section-flow" aria-labelledby="job-directions">
        <UiHeading as="h2" id="job-directions" size="md">{{ label('jobDirections') }}</UiHeading>
        <ul class="flex flex-wrap gap-2">
          <li v-for="direction in company.job_directions" :key="direction.id" class="max-w-full">
            <UiButton icon="jobs" variant="secondary" class="max-w-full whitespace-normal text-start"
              :to="{ name: 'jobs', query: { company_id: String(company.id), category_id: String(direction.id) } }">
              <span class="wrap-anywhere">{{ direction.name }} ({{ formatNumber(direction.jobs_count, {}, language.current) }})</span>
            </UiButton>
          </li>
        </ul>
      </section>
      <UiRegion v-if="featuredOpenings.length" layout="flow">
        <UiHeading as="h2" size="md">{{ label('jobs') }}</UiHeading>
        <JobList :jobs="featuredOpenings" :columns="featuredOpenings.length > 1 ? 2 : undefined" variant="compact" load-logos-when-visible />
      </UiRegion>
      <StateBlock v-else-if="!company.jobs_count" :title="label('empty')" />
    </section>
</template>
