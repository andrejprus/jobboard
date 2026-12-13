<script setup>
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';

const auth = useAuthStore();
const { text: t } = useLanguageStore();
</script>

<template>
    <article class="about-page" aria-labelledby="about-title">
        <header class="about-introduction">
            <div class="ui-section-flow">
                <UiHeading as="h1" size="xl" id="about-title">{{ t('navigation.public.about') }}</UiHeading>
                <p class="about-lead">{{ t('public.about.intro') }}</p>
                <p class="text-secondary">{{ t('public.about.body') }}</p>
                <div class="about-actions">
                    <UiButton icon="jobs" :to="{ name: 'jobs' }">{{ t('navigation.public.jobs') }}</UiButton>
                    <UiButton icon="companies" :to="{ name: 'companies' }" variant="secondary">{{ t('navigation.public.companies') }}</UiButton>
                </div>
            </div>
            <div class="about-illustration" aria-hidden="true">
                <span><UiIcon name="resume" size="category" /></span>
                <span><UiIcon name="lucide:handshake" size="empty" :stroke="1.5" /></span>
                <span><UiIcon name="companies" size="category" /></span>
            </div>
        </header>

        <div class="about-guide">
            <section aria-labelledby="about-candidate">
                <UiHeading as="h2" id="about-candidate">
                    <UiIcon name="candidate" size="primary" />{{ t('home.candidateTitle') }}
                </UiHeading>
                <p>{{ t('public.about.candidate') }}</p>
                <UiButton v-if="auth.isSeeker" icon="profile" variant="secondary" :to="{ name: 'candidate.profile' }">
                    {{ t('navigation.candidate.profile') }}
                </UiButton>
                <UiButton v-else-if="!auth.isAuthenticated" icon="register" variant="secondary" :to="{ name: 'register-candidate' }">
                    {{ t('home.candidateAction') }}
                </UiButton>
            </section>
            <section aria-labelledby="about-employer">
                <UiHeading as="h2" id="about-employer">
                    <UiIcon name="companies" size="primary" />{{ t('home.employerTitle') }}
                </UiHeading>
                <p>{{ t('public.about.employer') }}</p>
                <UiButton v-if="auth.isEmployer" icon="jobs" variant="secondary" :to="{ name: 'employer.dashboard' }">
                    {{ t('navigation.workspace.employer') }}
                </UiButton>
                <UiButton v-else-if="!auth.isAuthenticated" icon="companies" variant="secondary" :to="{ name: 'register-employer' }">
                    {{ t('home.employerAction') }}
                </UiButton>
            </section>
            <section aria-labelledby="about-decisions">
                <UiHeading as="h2" id="about-decisions">
                    <UiIcon name="security" size="primary" />{{ t('public.about.decisionsTitle') }}
                </UiHeading>
                <p>{{ t('public.about.decisions') }}</p>
                <UiButton icon="privacy" variant="secondary" :to="{ name: 'privacy' }">{{ t('navigation.public.privacy') }}</UiButton>
            </section>
        </div>

        <section class="about-support" aria-labelledby="about-support">
            <UiHeading as="h2" id="about-support">{{ t('public.about.supportTitle') }}</UiHeading>
            <UiButton icon="email" :to="{ name: 'contact' }">{{ t('navigation.public.contact') }}</UiButton>
        </section>
    </article>
</template>
