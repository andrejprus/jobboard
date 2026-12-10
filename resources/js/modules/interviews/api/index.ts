import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

export const answerInterview = (interviewId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    candidateApi.patch(`/interviews/${interviewId}`, ...request);

export const listCandidateInterviews = (...request: [options?: RequestOptions]) =>
    candidateApi.get('/interviews', ...request);

export const scheduleInterview = (...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.post('/interviews', ...request);

export const updateInterview = (interviewId: string | number, ...request: [input?: unknown, options?: RequestOptions]) =>
    employerApi.patch(`/interviews/${interviewId}`, ...request);
