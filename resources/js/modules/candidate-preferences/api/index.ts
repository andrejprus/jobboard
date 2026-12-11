import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import type { RequestOptions } from '@/api/client';
import type { CandidateWorkPreferencesFields, CandidateWorkPreferencesResponse } from '@/types/openapi.generated';

export const loadWorkPreferences = (options?: RequestOptions) =>
    candidateApi.get<CandidateWorkPreferencesResponse>(apiRoutes.audienceCandidatePreferencesShow(), options);

export const saveWorkPreferences = (input: CandidateWorkPreferencesFields, options?: RequestOptions) =>
    candidateApi.patch<CandidateWorkPreferencesResponse>(apiRoutes.audienceCandidatePreferencesUpdate(), input, options);
