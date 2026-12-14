<script setup lang="ts">
import { computed, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { SignInOption } from '@/types/openapi.generated';

const props = defineProps<{ accounts: Record<string, SignInOption>; disabled: boolean; selectedEmail?: string }>();
const emit = defineEmits<{ select: [credentials: SignInOption] }>();
const { text: t } = useLanguageStore();
const titleId = useId();
const roles = computed(() => [
    { key: 'admin', label: t('auth.accounts.admin'), icon: 'security' },
    { key: 'candidate', label: t('auth.accounts.candidate'), icon: 'candidate' },
    { key: 'employer', label: t('auth.accounts.employer'), icon: 'companies' },
] as const);
</script>

<template>
    <aside :aria-labelledby="titleId" class="sign-in-accounts" data-test="sign-in-accounts">
        <UiHeading :id="titleId" as="h2" size="md" class="sign-in-accounts-title">
            <UiIcon name="lucide:contact-round" size="primary" />
            {{ t('auth.accounts.title') }}
        </UiHeading>
        <ul class="sign-in-roles" role="list">
            <li v-for="role in roles" :key="role.key" :data-account-role="role.key" data-test="sign-in-account"
                :data-selected="selectedEmail === accounts[role.key].email || undefined">
                <UiHeading as="h3" size="sm" :id="`${titleId}-${role.key}`" class="sign-in-role">
                    <span class="sign-in-role-icon"><UiIcon :name="role.icon" size="navigation" /></span>
                    {{ role.label }}
                </UiHeading>
                <dl class="sign-in-credentials">
                    <dt><UiIcon name="email" /><span class="sr-only">{{ t('auth.accounts.username') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].email }}</dd>
                    <dt><UiIcon name="key" /><span class="sr-only">{{ t('common.password') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].password }}</dd>
                </dl>
                <UiButton :icon="selectedEmail === accounts[role.key].email ? 'confirm' : 'lucide:corner-up-left'"
                    variant="secondary" size="sm" :disabled="disabled" :aria-describedby="`${titleId}-${role.key}`"
                    @click="emit('select', props.accounts[role.key])">{{ t('auth.accounts.fill') }}</UiButton>
            </li>
        </ul>
    </aside>
</template>
