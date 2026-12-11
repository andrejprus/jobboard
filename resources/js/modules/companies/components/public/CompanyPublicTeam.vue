<script setup>
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { safePhoneUri } from '@/components/forms/phoneValue';
import { useLanguageStore } from '@/stores/language';

defineProps({ members: { type: Array, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <section class="space-y-3">
        <UiHeading as="h2" size="md">{{ t('company.manager.field.public_team_members') }}</UiHeading>
        <ul class="grid gap-3 sm:grid-cols-2">
            <li v-for="member in members" :key="member.id" class="ui-surface min-w-0 space-y-3 p-4">
                <div class="flex items-center gap-3">
                    <UiAvatar :name="member.name ?? ''" decorative />
                    <div class="min-w-0">
                        <UiHeading as="h3" size="sm" class="wrap-anywhere">{{ member.name }}</UiHeading>
                        <p v-if="member.job_title" class="text-sm text-secondary wrap-anywhere">{{ member.job_title }}</p>
                    </div>
                </div>
                <p v-if="member.description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ member.description }}</p>
                <div v-if="member.work_email || member.work_phone" class="flex flex-wrap gap-3 text-info wrap-anywhere">
                    <a v-if="member.work_email" :href="'mailto:' + member.work_email" class="underline">{{ member.work_email }}</a>
                    <a v-if="safePhoneUri(member.work_phone)" :href="safePhoneUri(member.work_phone)" class="underline">{{ member.work_phone }}</a>
                </div>
            </li>
        </ul>
    </section>
</template>
