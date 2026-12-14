<script setup lang="ts">
import { computed, onMounted, onScopeDispose, ref, shallowRef, useId } from 'vue';
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import type { SignInOption } from '@/types/openapi.generated';
import { loadSignInOptions } from '../api/session';

defineProps<{ disabled: boolean; selectedEmail?: string }>();
const emit = defineEmits<{ select: [credentials: SignInOption] }>();
const { text: t } = useLanguageStore();
const titleId = useId();
const roles = computed(() => [
    { key: 'admin', label: t('auth.accounts.admin'), icon: 'security' },
    { key: 'candidate', label: t('auth.accounts.candidate'), icon: 'candidate' },
    { key: 'employer', label: t('auth.accounts.employer'), icon: 'companies' },
] as const);

const accounts = shallowRef<Record<string, SignInOption>>();
const loading = ref(false);
const failed = ref(false);
let request: AbortController | undefined;

let retry: ReturnType<typeof setTimeout> | undefined;

async function refresh(recover = true) {
    if (request || accounts.value) return;
    clearTimeout(retry);
    retry = undefined;
    request = new AbortController();
    const { signal } = request;
    loading.value = true;
    failed.value = false;
    try {
        const { data } = await loadSignInOptions(signal);
        if (signal.aborted) return;
        const cards = Object.fromEntries(data.data.map(account => [account.cabinet, account]));
        const complete = roles.value.every(({ key }) => cards[key]?.email && cards[key].password);
        accounts.value = complete ? cards : undefined;
        failed.value = !complete && data.data.length > 0;
    } catch (reason) {
        if (signal.aborted) return;
        const status = (reason as { status?: number } | null)?.status;
        // A session change can cancel a lookup while the login view stays mounted.
        if (recover && (!status || status >= 500) && navigator.onLine) {
            retry = setTimeout(() => void refresh(false), 600);
            return;
        }
        failed.value = true;
    } finally {
        loading.value = retry !== undefined;
        request = undefined;
    }
}

function resume() {
    if (!document.hidden && !accounts.value) void refresh();
}

onMounted(() => {
    void refresh();
    window.addEventListener('online', resume);
    window.addEventListener('focus', resume);
    document.addEventListener('visibilitychange', resume);
});
onScopeDispose(() => {
    clearTimeout(retry);
    request?.abort();
    window.removeEventListener('online', resume);
    window.removeEventListener('focus', resume);
    document.removeEventListener('visibilitychange', resume);
});
</script>

<template>
    <aside :aria-labelledby="titleId" class="sign-in-accounts" data-test="sign-in-accounts">
        <UiHeading :id="titleId" as="h2" size="md" class="sign-in-accounts-title">
            <UiIcon name="lucide:contact-round" size="primary" />
            {{ t('auth.accounts.title') }}
        </UiHeading>
        <ul class="sign-in-roles" role="list">
            <li v-for="role in roles" :key="role.key" :data-account-role="role.key" data-test="sign-in-account"
                :data-selected="accounts && selectedEmail === accounts[role.key].email || undefined">
                <UiHeading as="h3" size="sm" :id="`${titleId}-${role.key}`" class="sign-in-role">
                    <label :for="accounts ? titleId + '-fill-' + role.key : undefined">
                        <span class="sign-in-role-icon"><UiIcon :name="role.icon" size="navigation" /></span>
                        {{ role.label }}
                    </label>
                </UiHeading>
                <UiSkeleton v-if="loading" class="col-span-full" width="70%" />
                <dl v-else-if="accounts" class="sign-in-credentials">
                    <dt><UiIcon name="email" /><span class="sr-only">{{ t('auth.accounts.username') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].email }}</dd>
                    <dt><UiIcon name="key" /><span class="sr-only">{{ t('common.password') }}</span></dt>
                    <dd dir="ltr">{{ accounts[role.key].password }}</dd>
                </dl>
                <UiButton v-if="accounts" :id="titleId + '-fill-' + role.key" :icon="selectedEmail === accounts[role.key].email ? 'confirm' : 'lucide:corner-up-left'"
                    variant="secondary" size="sm" :disabled="disabled" :aria-labelledby="titleId + '-' + role.key + ' ' + titleId + '-fill-' + role.key"
                    @click="emit('select', accounts[role.key])">{{ t('auth.accounts.fill') }}</UiButton>
            </li>
        </ul>
        <div v-if="!accounts" class="grid gap-3">
            <p class="text-sm" role="status" aria-live="polite">
                {{ loading ? t('common.ui.loading') : failed ? t('auth.accounts.failed') : t('auth.accounts.network') }}
            </p>
            <UiButton v-if="failed && !loading" icon="refresh" variant="secondary" :disabled="disabled" @click="refresh()">
                {{ t('common.retry') }}
            </UiButton>
        </div>
    </aside>
</template>
