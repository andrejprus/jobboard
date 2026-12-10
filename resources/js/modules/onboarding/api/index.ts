import api, { type RequestOptions } from '@/api/client';
import type { OnboardingResponse, OnboardingUpdate } from '@/types/openapi.generated';

export type OnboardingAudience = 'candidate' | 'employer';
export type OnboardingContext = { audience: OnboardingAudience; companyId?: string };
export type OnboardingStep = NonNullable<OnboardingResponse['data']['current_step']>;

const request = ({ audience, companyId }: OnboardingContext) => ({
    url: `/v1/${audience}/onboarding`,
    params: audience === 'employer' && companyId ? { company_id: companyId } : undefined,
});

export function loadOnboarding(context: OnboardingContext, options: RequestOptions) {
    const { url, params } = request(context);
    return api.get<OnboardingResponse>(url, { ...options, params });
}

export function updateOnboarding(context: OnboardingContext, update: OnboardingUpdate) {
    const { url, params } = request(context);
    return api.patch<OnboardingResponse>(url, update, { params });
}
