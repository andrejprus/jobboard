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
    let generation = 0;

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
        const current = generation;
        const { audience } = context.value;
        const companyId = data.value.company_id?.toString() ?? context.value.companyId;
        const selection = { audience, companyId };
        saving.value = true;
        try {
            const result = await updateOnboarding(selection, { operation, step, version: data.value.version });
            if (current !== generation) return false;
            data.value = result.data.data;
            // FormStepper owns focus and its model update when navigating through the list.
            if (operation !== 'visit') activeStep.value = data.value.current_step ?? undefined;
            return true;
        } catch (reason) {
            if (current !== generation) return false;
            if (reason instanceof ApiError && reason.status === 409) await refresh();
            throw new Error(errorMessage(reason), { cause: reason });
        } finally {
            if (current === generation) saving.value = false;
        }
    }

    watch(contextKey, () => {
        generation++;
        saving.value = false;
        data.value = undefined;
        activeStep.value = undefined;
        void refresh();
    }, { immediate: true });

    onScopeDispose(() => {
        generation++;
        controller?.abort();
    });

    return { data, error, loading, saving, activeStep, refresh, save };
}
