import * as apiRoutes from '@/generated/apiRoutes';
import api, { type RequestOptions } from '@/api/client';
import type { OnboardingResponse, OnboardingUpdate } from '@/types/openapi.generated';

export type OnboardingAudience = 'candidate' | 'employer';
export type OnboardingContext = { audience: OnboardingAudience; companyId?: string };
export type OnboardingStep = NonNullable<OnboardingResponse['data']['current_step']>;

const paramsFor = ({ audience, companyId }: OnboardingContext) =>
    audience === 'employer' && companyId ? { company_id: companyId } : undefined;

export function loadOnboarding(context: OnboardingContext, options: RequestOptions) {
    const url = context.audience === 'employer' ? apiRoutes.audienceEmployerOnboardingShow() : apiRoutes.audienceCandidateOnboardingShow();
    return api.get<OnboardingResponse>(url, { ...options, params: paramsFor(context) });
}

export function updateOnboarding(context: OnboardingContext, update: OnboardingUpdate) {
    const url = context.audience === 'employer' ? apiRoutes.audienceEmployerOnboardingUpdate() : apiRoutes.audienceCandidateOnboardingUpdate();
    return api.patch<OnboardingResponse>(url, update, { params: paramsFor(context) });
}
