import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import type { CandidateActivityStatsResponse } from '@/types/openapi.generated';

export const loadCandidateDashboard = candidateApi.dashboard;

export const loadCandidateStatistics = () => candidateApi.get<CandidateActivityStatsResponse>(apiRoutes.audienceCandidateStatistics());
