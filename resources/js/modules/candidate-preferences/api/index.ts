import { candidateApi } from '@/api/candidate';
import type { RequestOptions } from '@/api/client';
import type { CandidateWorkPreferencesFields, CandidateWorkPreferencesResponse } from '@/types/openapi.generated';

export const loadWorkPreferences = (options?: RequestOptions) =>
    candidateApi.get<CandidateWorkPreferencesResponse>('/preferences', options);

export const saveWorkPreferences = (input: CandidateWorkPreferencesFields, options?: RequestOptions) =>
    candidateApi.patch<CandidateWorkPreferencesResponse>('/preferences', input, options);
