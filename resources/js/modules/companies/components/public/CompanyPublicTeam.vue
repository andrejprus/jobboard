<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { safePhoneUri } from '@/components/forms/phoneValue';
import { useLanguageStore } from '@/stores/language';

defineProps({ members: { type: Array, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <UiRegion as="section" layout="flow">
        <UiHeading as="h2" size="md">{{ t('company.manager.field.public_team_members') }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2 sm:[&>:last-child:nth-child(odd)]:col-span-full">
            <UiCard variant="surface" as="li" v-for="member in members" :key="member.id" class="ui-section-flow content-start p-4">
                <div class="flex items-center gap-3">
                    <UiAvatar :name="member.name ?? ''" decorative />
                    <div class="grid min-w-0 gap-1">
                        <UiHeading as="h3" size="sm" class="wrap-anywhere">{{ member.name }}</UiHeading>
                        <p v-if="member.job_title" class="text-sm text-secondary wrap-anywhere">{{ member.job_title }}</p>
                    </div>
                </div>
                <p v-if="member.description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ member.description }}</p>
                <div v-if="member.work_email || member.work_phone" class="flex flex-wrap gap-3 text-info wrap-anywhere">
                    <UiLink purpose="text" v-if="member.work_email" :href="'mailto:' + member.work_email" class="underline">{{ member.work_email }}</UiLink>
                    <UiLink purpose="text" v-if="safePhoneUri(member.work_phone)" :href="safePhoneUri(member.work_phone)" class="underline">{{ member.work_phone }}</UiLink>
                </div>
            </UiCard>
        </ul>
    </UiRegion>
</template>
