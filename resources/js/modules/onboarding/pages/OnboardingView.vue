<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import UiBadge from '@/components/data-display/UiBadge.vue';
import FormStepper from '@/components/forms/FormStepper.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import PageHeader from '@/components/layouts/PageHeader.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';
import type { OnboardingAudience, OnboardingContext, OnboardingStep } from '../api';
import { useOnboarding } from '../composables/useOnboarding';
import { destination, onboardingSteps } from '../steps';

const props = defineProps<{ audience: OnboardingAudience }>();
const route = useRoute();
const language = useLanguageStore();
const { text: t } = language;
const context = computed<OnboardingContext>(() => ({
    audience: props.audience,
    companyId: typeof route.query.company_id === 'string' ? route.query.company_id : undefined,
}));
const { data, error, loading, saving, activeStep, refresh, save } = useOnboarding(context);
const feedback = ref('');
const dashboard = computed(() => ({
    name: props.audience + '.dashboard',
    query: { company_id: data.value?.company_id ?? context.value.companyId },
}));
const statusLabels = computed(() => ({
    pending: t('onboarding.pending'),
    done: t('onboarding.done'),
    skipped: t('onboarding.skipped'),
    submitted: t('onboarding.submitted'),
    unavailable: t('onboarding.unavailable'),
}));
const statusTones = { pending: 'neutral', done: 'success', skipped: 'neutral', submitted: 'info', unavailable: 'neutral' };
const steps = computed(() => (data.value?.steps ?? []).map(({ id, status }) => ({
    value: id,
    label: t(onboardingSteps[id].title),
    status: statusLabels.value[status],
    tone: statusTones[status],
    disabled: status === 'unavailable',
})));
const selected = computed(() => data.value?.steps.find(({ id }) => id === activeStep.value));
const actionLabel = computed(() => {
    if (selected.value?.id !== 'vacancy') return t('onboarding.open');
    return selected.value.status === 'done' ? t('navigation.employer.jobs') : t('navigation.postJob');
});
const available = computed(() => (data.value?.steps ?? []).filter(({ status }) => status !== 'unavailable'));
const resolved = computed(() => available.value.filter(({ status }) => status !== 'pending').length);
const completed = computed(() => Boolean(data.value?.finished_at));

function visit(step: OnboardingStep) {
    feedback.value = '';
    return save('visit', step);
}

async function act(operation: 'skip' | 'review' | 'finish') {
    feedback.value = '';
    try {
        await save(operation, operation === 'finish' ? undefined : activeStep.value ?? undefined);
    } catch (reason) {
        feedback.value = reason instanceof Error ? reason.message : t('errors.actionFailed');
    }
}
</script>

<template>
    <PageHeader :title="t('onboarding.title')" :description="t('onboarding.description')">
        <template #actions>
            <UiButton icon="dashboard" :to="dashboard" variant="secondary">{{ t('onboarding.dashboard') }}</UiButton>
        </template>
    </PageHeader>

    <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh" />
    <StateBlock v-else-if="loading && !data" state="loading" />
    <StateBlock v-else-if="!steps.length" :title="t('onboarding.companyNeeded')">
        <template #action><UiButton icon="add" :to="{ name: 'employer.company', query: { setup: '1' } }">{{ t('employer.ui.create-company') }}</UiButton></template>
    </StateBlock>
    <UiCard v-else-if="completed">
        <UiRegion layout="flow">
            <UiHeading as="h2">{{ t('onboarding.finished') }}</UiHeading>
            <UiText inherit class="text-secondary">{{ t('onboarding.finishedDescription') }}</UiText>
            <UiButton icon="dashboard" :to="dashboard" class="justify-self-start">{{ t('onboarding.dashboard') }}</UiButton>
        </UiRegion>
    </UiCard>
    <UiRegion v-else class="min-w-0 space-y-5">
        <UiCard variant="surface" as="div" class="p-4">
            <UiProgress :value="resolved" :max="available.length" :label="t('onboarding.progress')" show-value />
        </UiCard>

        <FormStepper v-model="activeStep" :steps="steps" :label="t('onboarding.title')" :loading="loading"
            :disabled="saving" :before-change="visit" focus-on-change>
            <template #step-status="{ step }">
                <UiBadge :variant="step.tone" size="sm">{{ step.status }}</UiBadge>
            </template>
            <template #default="{ step }">
                <UiCard variant="surface" as="div" v-if="selected" class="min-w-0 space-y-3 p-4 sm:p-5">
                    <UiRegion layout="actions" class="items-baseline justify-between">
                        <UiHeading as="h2" class="wrap-anywhere">{{ step.label }}</UiHeading>
                        <UiText as="span" inherit class="text-sm text-secondary">{{ selected.required ? t('onboarding.required') : t('onboarding.optional') }}</UiText>
                    </UiRegion>
                    <UiText inherit v-if="selected.id === 'privacy'" class="text-sm text-secondary">{{ t('onboarding.privacyHelp') }}</UiText>
                    <UiText inherit v-if="selected.id === 'verification'" class="text-sm text-secondary">{{ t('onboarding.verificationHelp') }}</UiText>
                    <UiRegion layout="actions" class="items-center">
                        <UiButton icon="forward" :to="destination(selected.id, data?.company_id, selected.status === 'done')"
                            :variant="selected.status === 'done' ? 'secondary' : 'primary'" :disabled="saving || loading">
                            {{ actionLabel }}
                        </UiButton>
                        <UiButton icon="confirm" v-if="selected.id === 'privacy' && selected.status !== 'done'" variant="secondary"
                            :disabled="saving || loading" @click="act('review')">{{ t('onboarding.reviewed') }}</UiButton>
                        <UiButton icon="forward" v-if="!selected.required && selected.status === 'pending'" variant="ghost"
                            :disabled="saving || loading" @click="act('skip')">{{ t('onboarding.skip') }}</UiButton>
                    </UiRegion>
                </UiCard>
            </template>
            <template #actions="{ previous, next, change, disabled }">
                <UiButton icon="back" v-if="previous" variant="secondary" :disabled="disabled" @click="change(previous)">{{ t('jobs.search.previous') }}</UiButton>
                <UiButton icon="forward" v-if="next" variant="secondary" :disabled="disabled" @click="change(next)">{{ t('jobs.search.next') }}</UiButton>
                <UiButton icon="confirm" v-if="data?.can_finish" :loading="saving" :disabled="disabled" @click="act('finish')">{{ t('onboarding.finish') }}</UiButton>
            </template>
        </FormStepper>
        <UiAlert v-if="feedback" variant="danger" announce>{{ feedback }}</UiAlert>
    </UiRegion>
</template>
