<script setup lang="ts">
import { computed, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { DemoAccounts } from '../preview';

const props = defineProps<{ accounts: DemoAccounts; disabled: boolean; preview?: boolean; selectedEmail?: string }>();
const emit = defineEmits<{ select: [credentials: DemoAccounts[keyof DemoAccounts]] }>();
const { text: t } = useLanguageStore();
const titleId = useId();
const roles = computed(() => [
    { key: 'admin', label: t('auth.demo.admin'), icon: 'security' },
    { key: 'candidate', label: t('auth.demo.candidate'), icon: 'candidate' },
    { key: 'employer', label: t('auth.demo.employer'), icon: 'companies' },
] as const);
</script>

<template>
    <aside :aria-labelledby="titleId" class="sign-in-accounts" data-test="demo-sign-in">
        <UiHeading :id="titleId" as="h2" size="md" class="sign-in-accounts-title">
            <UiIcon name="lucide:contact-round" size="primary" />
            {{ t('auth.demo.title') }}
        </UiHeading>
        <ul class="sign-in-roles" role="list">
            <li v-for="role in roles" :key="role.key" :data-account-role="role.key" data-test="demo-account"
                :data-selected="selectedEmail === accounts[role.key].email || undefined">
                <UiHeading as="h3" size="sm" :id="`${titleId}-${role.key}`" class="sign-in-role">
                    <span class="sign-in-role-icon"><UiIcon :name="role.icon" size="navigation" /></span>
                    {{ role.label }}
                </UiHeading>
                <dl class="sign-in-credentials">
                    <dt><UiIcon name="email" /><span class="sr-only">{{ t('auth.demo.username') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].email }}</dd>
                    <dt><UiIcon name="key" /><span class="sr-only">{{ t('common.password') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].password }}</dd>
                </dl>
                <UiButton :icon="selectedEmail === accounts[role.key].email ? 'confirm' : 'lucide:corner-up-left'"
                    variant="secondary" size="sm" :disabled="disabled" :aria-describedby="`${titleId}-${role.key}`"
                    @click="emit('select', props.accounts[role.key])">{{ t('auth.demo.fill') }}</UiButton>
            </li>
        </ul>
        <p v-if="preview" class="sign-in-preview" data-test="preview-notice">
            <UiIcon name="lucide:eye" size="button" />
            {{ t('auth.demo.preview') }}
        </p>
    </aside>
</template>
