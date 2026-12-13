<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { safeWebUrl } from '@/components/forms/safeWebUrl';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';

defineProps({ certifications: { type: Array, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion as="section" layout="flow">
        <UiHeading as="h2" size="md">{{ t('company.directory.field.certification_ids') }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
            <UiCard variant="surface" as="li" v-for="certificate in certifications" :key="certificate.id" class="ui-section-flow content-start p-4">
                <UiHeading as="h3" size="sm" class="flex items-center gap-2 wrap-anywhere">
                    <UiIcon name="certificate" size="navigation" class="text-primary" />
                    {{ certificate.title }}
                </UiHeading>
                <p v-if="certificate.type || certificate.issuer" class="text-secondary wrap-anywhere">
                    {{ [certificate.type, certificate.issuer].filter(Boolean).join(' · ') }}
                </p>
                <UiStatusBadge v-if="certificate.verification_status" class="justify-self-start" :status="certificate.verification_status"
                    :label="t('enums.company_verification_status.' + certificate.verification_status + '.label')"
                    :icon="certificate.verification_status === 'verified' ? 'verification' : undefined" />
                <p v-if="certificate.description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ certificate.description }}</p>
                <dl v-if="certificate.issued_at || certificate.expires_at" class="text-sm space-y-2">
                    <UiDescriptionItem v-if="certificate.issued_at" class="flex flex-wrap gap-2" icon="calendar" :label="t('company.manager.field.issued_at')">
                        <time :datetime="certificate.issued_at">{{ formatDate(certificate.issued_at) }}</time>
                    </UiDescriptionItem>
                    <UiDescriptionItem v-if="certificate.expires_at" class="flex flex-wrap gap-2" icon="calendar" :label="t('company.manager.field.expires_at')">
                        <time :datetime="certificate.expires_at">{{ formatDate(certificate.expires_at) }}</time>
                    </UiDescriptionItem>
                </dl>
                <UiButton v-if="safeWebUrl(certificate.credential_url)" :href="certificate.credential_url" icon="verification" variant="secondary" size="sm"
                    class="justify-self-start" target="_blank" rel="noopener noreferrer">{{ t('company.public.verifyCertificate') }}</UiButton>
            </UiCard>
        </ul>
    </UiRegion>
</template>
