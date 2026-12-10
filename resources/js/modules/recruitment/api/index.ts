import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { RecruitmentPipelineResponse } from '@/types/openapi.generated';
import type { PipelineStageInput, RecruitmentTaskInput, ScorecardInput } from '@/modules/recruitment/types/recruitment';

export const createRecruitmentTask = (input: RecruitmentTaskInput, options?: RequestOptions) =>
    employerApi.post('/tasks', input, options);

export const createScorecardTemplate = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post('/scorecards/templates', ...request);

export const matchCandidates = (jobId: string | number, employer: boolean, ...request: [options?: RequestOptions]) =>
    api.get(`${employer ? '/v1/employer' : ''}/jobs/${jobId}/matches`, ...request);

export const listScorecardCategories = (...request: [options?: RequestOptions]) =>
    api.get('/v1/public/categories', ...request);

export const loadRecruitmentPipeline = (options?: RequestOptions) =>
    employerApi.get<RecruitmentPipelineResponse>('/pipeline', options);

export const movePipelineApplication = (applicationId: string | number, ...request: [input: { stage_key: string }, options?: RequestOptions]) =>
    employerApi.patch(`/applications/${applicationId}/stage`, ...request);

export const replacePipelineStages = (input: { stages: PipelineStageInput[] }, options?: RequestOptions) =>
    employerApi.put('/pipeline/stages', input, options);

export const saveScorecard = (applicationId: string | number, input: ScorecardInput, options?: RequestOptions) =>
    employerApi.put(`/applications/${applicationId}/scorecards`, input, options);

export const updateRecruitmentTask = (taskId: string | number, input: Partial<RecruitmentTaskInput>, options?: RequestOptions) =>
    employerApi.patch(`/tasks/${taskId}`, input, options);
