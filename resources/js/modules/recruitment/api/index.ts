import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const createRecruitmentTask = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post('/tasks', ...request);

export const createScorecardTemplate = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post('/scorecards/templates', ...request);

export const matchCandidates = (jobId: string | number, employer: boolean, ...request: [options?: RequestOptions]) =>
    api.get(`${employer ? '/v1/employer' : ''}/jobs/${jobId}/matches`, ...request);

export const listScorecardCategories = (...request: [options?: RequestOptions]) =>
    api.get('/v1/public/categories', ...request);

export const movePipelineApplication = (applicationId: string | number, ...request: [input: { stage_key: string }, options?: RequestOptions]) =>
    employerApi.patch(`/applications/${applicationId}/stage`, ...request);

export const replacePipelineStages = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.put('/pipeline/stages', ...request);

export const saveScorecard = (applicationId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.put(`/applications/${applicationId}/scorecards`, ...request);

export const updateRecruitmentTask = (taskId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/tasks/${taskId}`, ...request);
