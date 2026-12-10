import { candidateApi } from '@/api/candidate';
import type { CandidateActivityStatsResponse } from '@/types/openapi.generated';

export const loadCandidateDashboard = candidateApi.dashboard;

export const loadCandidateStatistics = () => candidateApi.get<CandidateActivityStatsResponse>('/statistics');
