<script setup>
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { useLanguageStore } from '@/stores/language';
import { candidateApplicationStatus, link, moment, statusLabel } from '@/composables/candidateWorkspace';

defineProps({ application: Object });
const language = useLanguageStore();
const { text: t } = language;
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 wrap-anywhere">
            <UiHeading as="h2" :id="`application-${application.id}-heading`" class="font-semibold text-strong" tabindex="-1">
                <UiLink v-if="application.job && application.job_available !== false" :to="{ name: 'job-details', params: { slug: application.job.slug } }" purpose="record" :class="link">
                    {{ application.job.title }}
                </UiLink>
                <template v-else>{{ application.job?.title ?? t('common.ui.vacancy-unavailable') }}</template>
            </UiHeading>
            <p v-if="application.job?.company?.name" class="mt-1 text-sm text-secondary">{{ application.job.company.name }}</p>
        </div>
        <UiStatusBadge :status="candidateApplicationStatus(application)" :label="statusLabel(candidateApplicationStatus(application))" />
    </div>

    <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-sm text-secondary">
        <UiDescriptionItem v-if="application.created_at" icon="calendar" :label="t('applications.history.submittedAt')" term-class="font-medium text-strong">
            <time :datetime="application.created_at">{{ moment(application.created_at) }}</time>
        </UiDescriptionItem>
        <UiDescriptionItem v-if="application.updated_at" icon="calendar" :label="t('applications.history.updatedAt')" term-class="font-medium text-strong">
            <time :datetime="application.updated_at">{{ moment(application.updated_at) }}</time>
        </UiDescriptionItem>
    </dl>
</template>
