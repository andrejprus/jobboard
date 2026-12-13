<script setup lang="ts">
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import { computed, useId } from 'vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { CompanySize, CompanyVerificationStatus, PublicEnumGroup } from '@/generated/enums';
import { enumLabel } from '@/components/forms/enumOptions';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { PublicCompanyDirectoryResponse } from '@/types/openapi.generated';

type Branding = {
    tagline?: string | null;
    city?: string | null;
    size_group?: string | null;
    work_modes?: string[];
    benefits?: string[];
    technologies?: string[];
};
const props = withDefaults(defineProps<{
    company: PublicCompanyDirectoryResponse['data'][number] & { branding?: Branding | null };
    variant?: 'compact' | 'standard' | 'detailed' | 'horizontal';
}>(), { variant: 'standard' });
const language = useLanguageStore();
const { text: t } = language;
const titleId = useId();
const profile = computed(() => ({ name: 'company-details', params: { slug: props.company.slug } }));
const vacancies = computed(() => ({ name: 'jobs', query: { company_id: String(props.company.id) } }));
const companySize = computed(() => {
    const stored = props.company.directory?.size;
    if (props.company.branding?.size_group) return enumLabel(PublicEnumGroup.CompanySize, props.company.branding.size_group, t);
    return Object.values(CompanySize).some((size) => size === stored) && stored
        ? enumLabel(PublicEnumGroup.CompanySize, stored, t)
        : stored;
});
</script>

<template>
    <UiCard as="article" class="h-full" :data-company-card-variant="variant" :aria-labelledby="titleId" data-test="company-directory-card">
        <div :class="variant === 'horizontal' ? 'grid gap-3 sm:grid-cols-2 sm:items-start' : 'space-y-3'">
        <header class="flex min-w-0 items-center gap-3">
            <UiAvatar class="shrink-0" :src="company.logo ?? ''" :name="company.name" decorative />
            <div class="min-w-0 space-y-1">
                <UiHeading as="h2" :id="titleId" size="sm" class="wrap-anywhere">{{ company.name }}</UiHeading>
                <UiStatusBadge v-if="company.verified" :status="CompanyVerificationStatus.Verified"
                    :label="t('company.public.verified')" :dot="false" />
            </div>
        </header>
        <div class="space-y-3 text-sm text-secondary wrap-anywhere">
            <p v-if="variant !== 'compact' && company.directory?.short_description">{{ company.directory.short_description }}</p>
            <dl v-if="company.directory?.industry || company.directory?.size || company.directory?.country" class="space-y-2">
                <div v-if="company.directory.country" class="flex flex-wrap items-center gap-2">
                    <dt class="sr-only">{{ t('geography.country') }}</dt>
                    <dd class="flex items-center gap-2"><UiCountryFlag :code="company.directory.country_code"><UiIcon name="location" /></UiCountryFlag>{{ [company.branding?.city, company.directory.country].filter(Boolean).join(', ') }}</dd>
                </div>
                <UiDescriptionItem v-if="company.directory.industry" class="flex flex-wrap gap-x-2" icon="companies" :label="t('company.editor.field.industry')" term-class="text-muted">
                    {{ company.directory.industry }}
                </UiDescriptionItem>
                <UiDescriptionItem v-if="companySize" class="flex flex-wrap gap-x-2" icon="statistics" :label="t('company.editor.field.size')" term-class="text-muted">
                    {{ companySize }}
                </UiDescriptionItem>
            </dl>
            <p v-if="variant !== 'compact' && company.branding?.work_modes?.length" class="flex items-center gap-2">
                <UiIcon name="jobs" />{{ company.branding.work_modes.map((mode) => enumLabel(PublicEnumGroup.JobWorkMode, mode, t)).join(' · ') }}
            </p>
            <p v-if="variant === 'detailed' && company.branding?.benefits?.length" class="flex items-center gap-2">
                <UiIcon name="favorites" />{{ company.branding.benefits.join(' · ') }}
            </p>
            <p v-if="variant === 'detailed' && company.branding?.technologies?.length" class="flex items-center gap-2">
                <UiIcon name="skills" />{{ company.branding.technologies.join(' · ') }}
            </p>
            <p>{{ t('company.ui.value1-open-vacancies', undefined, { value1: formatNumber(company.jobs_count, {}, language.current) }) }}</p>
        </div>
        </div>
        <template #footer>
            <div class="flex flex-wrap items-center gap-2">
                <UiButton icon="candidate" :to="profile" variant="secondary" :aria-label="company.name + ' · ' + t('company.directory.profile')">
                    {{ t('company.directory.profile') }}
                </UiButton>
                <UiButton icon="jobs" v-if="company.jobs_count > 0" :to="vacancies" variant="ghost"
                    :aria-label="company.name + ' · ' + t('company.public.jobs')">{{ t('company.public.jobs') }}</UiButton>
            </div>
        </template>
    </UiCard>
</template>
