<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiText from '@/components/ui/UiText.vue';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import UiBadge from '@/components/data-display/UiBadge.vue';
import FormStepper from '@/components/forms/FormStepper.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import OnboardingSummary from '../components/OnboardingSummary.vue';
import '../../../../scss/components/_onboarding.scss';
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
watch(context, () => { feedback.value = ''; });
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
    icon: onboardingSteps[id].icon,
    help: onboardingSteps[id].help,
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
    <OnboardingSummary :audience="audience" :dashboard="dashboard" :value="resolved" :total="available.length"
        :finished="completed" :loading="loading && !data" />

    <StateBlock v-if="error" state="error" :message="error" :action-label="t('common.retry')" @action="refresh" />
    <StateBlock v-else-if="loading && !data" state="loading" />
    <StateBlock v-else-if="!steps.length" :title="t('onboarding.companyNeeded')">
        <template #action><UiButton icon="add" :to="{ name: 'employer.company', query: { setup: '1' } }">{{ t('employer.ui.create-company') }}</UiButton></template>
    </StateBlock>
    <UiRegion v-else-if="!completed" class="onboarding-workspace">
        <FormStepper :key="data?.company_id ?? audience" v-model="activeStep" :steps="steps" :label="t('onboarding.title')"
            class="onboarding-steps" :loading="loading" :disabled="saving" :before-change="visit" focus-on-change>
            <template #step-status="{ step }">
                <UiBadge :variant="step.tone" size="sm">{{ step.status }}</UiBadge>
            </template>
            <template #default="{ step, index }">
                <UiCard v-if="selected" :key="step.value" variant="surface" as="div" class="onboarding-focus">
                    <UiRegion layout="toolbar">
                        <UiIcon :name="step.icon" size="category" class="onboarding-glyph" decorative />
                        <UiBadge :variant="step.tone">{{ step.status }}</UiBadge>
                    </UiRegion>
                    <UiRegion class="space-y-2">
                        <UiText as="span" inherit class="text-sm font-semibold text-secondary">
                            {{ index + 1 }} / {{ steps.length }} · {{ selected.required ? t('onboarding.required') : t('onboarding.optional') }}
                        </UiText>
                        <UiHeading as="h2" size="lg" class="wrap-anywhere">{{ step.label }}</UiHeading>
                        <UiText v-if="step.help" inherit class="text-secondary">{{ t(step.help) }}</UiText>
                    </UiRegion>
                    <UiRegion layout="actions" class="items-center">
                        <UiButton :icon="step.icon" :to="destination(selected.id, data?.company_id, selected.status === 'done')"
                            :variant="selected.status === 'done' ? 'secondary' : 'primary'" :disabled="saving || loading">
                            {{ actionLabel }}
                        </UiButton>
                        <UiButton icon="confirm" v-if="selected.id === 'privacy' && selected.status !== 'done'" variant="secondary"
                            :disabled="saving || loading" @click="act('review')">{{ t('onboarding.reviewed') }}</UiButton>
                        <UiButton icon="forward" v-if="!selected.required && selected.status === 'pending'" variant="ghost"
                            :disabled="saving || loading" @click="act('skip')">{{ t('onboarding.skip') }}</UiButton>
                    </UiRegion>
                    <UiAlert v-if="feedback" variant="danger" announce>{{ feedback }}</UiAlert>
                </UiCard>
            </template>
            <template #actions="{ previous, next, change, disabled }">
                <UiButton icon="back" v-if="previous" variant="secondary" :disabled="disabled" @click="change(previous)">{{ t('jobs.search.previous') }}</UiButton>
                <UiButton icon="forward" v-if="next" variant="secondary" :disabled="disabled" @click="change(next)">{{ t('jobs.search.next') }}</UiButton>
                <UiButton icon="confirm" v-if="data?.can_finish" :loading="saving" :disabled="disabled" @click="act('finish')">{{ t('onboarding.finish') }}</UiButton>
            </template>
        </FormStepper>
    </UiRegion>
</template>
