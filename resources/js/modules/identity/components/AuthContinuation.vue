<script setup lang="ts">
import UiButton from '@/components/ui/UiButton.vue';
import { pagePath } from '@/router/pagePath';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

defineProps<{ next: string }>();
const auth = useAuthStore();
const { text: t } = useLanguageStore();
</script>

<template>
    <UiButton single-line :icon="auth.isAuthenticated ? 'forward' : 'login'" :to="auth.isAuthenticated ? next : pagePath('login')">
        {{ auth.isAuthenticated ? t('auth.continue') : t('auth.signIn') }}
    </UiButton>
</template>
