import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { ApiEnvelope } from '@/types/api';
import type { Interview, InterviewAnswer, InterviewSchedule, InterviewUpdate } from '@/modules/interviews/types/interview';

export const answerInterview = (interviewId: string | number, input: InterviewAnswer, options?: RequestOptions) =>
    candidateApi.patch<ApiEnvelope<Interview>>(`/interviews/${interviewId}`, input, options);

export const listCandidateInterviews = (...request: [options?: RequestOptions]) =>
    candidateApi.get<ApiEnvelope<Interview[]>>('/interviews', ...request);

export const scheduleInterview = (input: InterviewSchedule & { application_id: number }, options?: RequestOptions) =>
    employerApi.post<ApiEnvelope<Interview>>('/interviews', input, options);

export const updateInterview = (interviewId: string | number, input: InterviewUpdate, options?: RequestOptions) =>
    employerApi.patch<ApiEnvelope<Interview>>(`/interviews/${interviewId}`, input, options);
