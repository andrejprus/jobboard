<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ documents: { type: Array, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <div class="ui-section-flow py-4">
        <UiHeading as="h2" size="md">{{ t('company.public.documents') }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
            <UiCard variant="surface" as="li" v-for="document in documents" :key="document.id" class="flex min-w-0 flex-wrap items-center justify-between gap-3 p-4">
                <div class="flex min-w-0 items-center gap-2">
                    <UiIcon name="document" size="navigation" class="text-primary" />
                    <div class="grid min-w-0 gap-1">
                        <p class="font-semibold wrap-anywhere">{{ document.title }}</p>
                        <p class="text-sm text-secondary">{{ t('enums.company_document_type.' + document.type + '.label') }}</p>
                    </div>
                </div>
                <UiButton :href="document.download_url" variant="secondary" icon="download" :aria-label="t('common.ui.download') + ' · ' + document.title">
                    {{ t('common.ui.download') }}
                </UiButton>
            </UiCard>
        </ul>
    </div>
</template>
