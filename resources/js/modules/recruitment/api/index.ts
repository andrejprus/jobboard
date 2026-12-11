import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { RecruitmentPipelineResponse, RecruitmentPipelineStagesInput, RecruitmentPipelineStagesResponse } from '@/types/openapi.generated';
import type { RecruitmentTaskInput, ScorecardInput } from '@/modules/recruitment/types/recruitment';

export const createRecruitmentTask = (input: RecruitmentTaskInput, options?: RequestOptions) =>
    employerApi.post(apiRoutes.audienceEmployerTasksStore(), input, options);

export const createScorecardTemplate = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post(apiRoutes.audienceEmployerScorecardsTemplatesStore(), ...request);

export const matchCandidates = (jobId: string | number, employer: boolean, ...request: [options?: RequestOptions]) =>
    api.get(employer ? apiRoutes.audienceEmployerJobsMatches(jobId) : apiRoutes.legacyJobsMatches(jobId), ...request);

export const listScorecardCategories = (...request: [options?: RequestOptions]) =>
    api.get(apiRoutes.audiencePublicCategoriesIndex(), ...request);

export const loadRecruitmentPipeline = (options?: RequestOptions) =>
    employerApi.get<RecruitmentPipelineResponse>(apiRoutes.audienceEmployerPipeline(), options);

export const replacePipelineStages = (input: RecruitmentPipelineStagesInput, options?: RequestOptions) =>
    employerApi.put<RecruitmentPipelineStagesResponse>(apiRoutes.audienceEmployerPipelineStagesUpdate(), input, options);

export const saveScorecard = (applicationId: string | number, input: ScorecardInput, options?: RequestOptions) =>
    employerApi.put(apiRoutes.audienceEmployerScorecardsSave(applicationId), input, options);

export const updateRecruitmentTask = (taskId: string | number, input: Partial<RecruitmentTaskInput>, options?: RequestOptions) =>
    employerApi.patch(apiRoutes.audienceEmployerTasksUpdate(taskId), input, options);
