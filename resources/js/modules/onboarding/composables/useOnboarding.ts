import { computed, onScopeDispose, ref, shallowRef, watch, type Ref } from 'vue';
import { ApiError } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import type { OnboardingResponse, OnboardingUpdate } from '@/types/openapi.generated';
import { loadOnboarding, updateOnboarding, type OnboardingContext, type OnboardingStep } from '../api';

export function useOnboarding(context: Ref<OnboardingContext>) {
    const data = shallowRef<OnboardingResponse['data']>();
    const error = ref('');
    const loading = ref(true);
    const saving = ref(false);
    const activeStep = ref<OnboardingStep>();
    const contextKey = computed(() => `${context.value.audience}:${context.value.companyId ?? ''}`);
    let controller: AbortController | undefined;
    let active = true;

    async function refresh() {
        controller?.abort();
        const request = new AbortController();
        controller = request;
        error.value = '';
        loading.value = true;
        try {
            const response = await loadOnboarding(context.value, { signal: request.signal, fresh: true });
            if (!request.signal.aborted) {
                data.value = response.data.data;
                activeStep.value = data.value.current_step ?? undefined;
            }
        } catch (reason) {
            if (!request.signal.aborted) error.value = errorMessage(reason);
        } finally {
            if (!request.signal.aborted) loading.value = false;
        }
    }

    async function save(operation: OnboardingUpdate['operation'], step?: OnboardingStep) {
        if (saving.value || !data.value || loading.value) return false;
        const key = contextKey.value;
        const selection = context.value;
        saving.value = true;
        try {
            const result = await updateOnboarding(selection, { operation, step, version: data.value.version });
            if (!active || key !== contextKey.value) return false;
            data.value = result.data.data;
            // FormStepper owns focus and its model update when navigating through the list.
            if (operation !== 'visit') activeStep.value = data.value.current_step ?? undefined;
            return true;
        } catch (reason) {
            if (!active || key !== contextKey.value) return false;
            if (reason instanceof ApiError && reason.status === 409) await refresh();
            throw new Error(errorMessage(reason));
        } finally {
            saving.value = false;
        }
    }

    watch(contextKey, () => {
        data.value = undefined;
        activeStep.value = undefined;
        void refresh();
    }, { immediate: true });

    onScopeDispose(() => {
        active = false;
        controller?.abort();
    });

    return { data, error, loading, saving, activeStep, refresh, save };
}
