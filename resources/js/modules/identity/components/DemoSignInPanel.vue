<script setup lang="ts">
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import { computed, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';

type Role = 'admin' | 'candidate' | 'employer';
type Credentials = { email: string; password: string };

const props = defineProps<{ accounts: Record<Role, Credentials>; disabled: boolean }>();
const emit = defineEmits<{ select: [credentials: Credentials] }>();
const { text: t } = useLanguageStore();
const titleId = useId();
const roles = computed(() => [
    { key: 'admin', label: t('auth.demo.admin'), icon: 'security' },
    { key: 'candidate', label: t('auth.demo.candidate'), icon: 'candidate' },
    { key: 'employer', label: t('auth.demo.employer'), icon: 'companies' },
] as const);
</script>

<template>
    <UiCard as="aside" padding="lg" :aria-labelledby="titleId" class="w-full min-w-0" data-test="demo-sign-in">
        <div class="grid gap-4">
            <UiHeading :id="titleId" as="h2" size="md">{{ t('auth.demo.title') }}</UiHeading>
            <ul class="divide-y divide-subtle overflow-hidden rounded-lg border border-subtle">
                <li v-for="role in roles" :key="role.key" :data-account-role="role.key" data-test="demo-account"
                    class="grid gap-3 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <UiHeading as="h3" size="sm" :id="`${titleId}-${role.key}`" class="flex items-center gap-2">
                            <UiIcon :name="role.icon" size="navigation" class="text-primary" />
                            {{ role.label }}
                        </UiHeading>
                        <UiButton icon="edit" variant="secondary" size="sm" :disabled="disabled" :aria-describedby="`${titleId}-${role.key}`"
                            @click="emit('select', props.accounts[role.key])">{{ t('auth.demo.fill') }}</UiButton>
                    </div>
                    <dl class="grid gap-y-2 text-sm sm:grid-cols-2 sm:items-baseline sm:gap-x-3 sm:gap-y-1">
                        <UiDescriptionItem class="grid min-w-0 sm:contents" icon="profile" :label="t('auth.demo.username')" term-class="wrap-anywhere text-muted">
                            <code class="wrap-anywhere" dir="ltr">{{ accounts[role.key].email }}</code>
                        </UiDescriptionItem>
                        <UiDescriptionItem class="grid min-w-0 sm:contents" icon="password" :label="t('common.password')" term-class="wrap-anywhere text-muted">
                            <code class="wrap-anywhere" dir="ltr">{{ accounts[role.key].password }}</code>
                        </UiDescriptionItem>
                    </dl>
                </li>
            </ul>
        </div>
    </UiCard>
</template>
