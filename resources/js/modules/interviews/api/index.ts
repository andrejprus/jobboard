import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { CandidateInterviewPage, CandidateInterviewResponse, EmployerInterviewPage, EmployerInterviewResponse,
    InterviewCalendarResponse, InterviewHistoryPage, InterviewResponseInput, ScheduleInterviewInput, UpdateInterviewInput } from '@/types/openapi.generated';

export const answerInterview = (interviewId: string | number, input: InterviewResponseInput, options?: RequestOptions) =>
    candidateApi.patch<CandidateInterviewResponse>(`/interviews/${interviewId}`, input, options);

export const listCandidateInterviews = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateInterviewPage>('/interviews', ...request);

export const scheduleInterview = (input: ScheduleInterviewInput, options?: RequestOptions) =>
    employerApi.post<EmployerInterviewResponse>('/interviews', input, options);

export const updateInterview = (interviewId: string | number, input: UpdateInterviewInput, options?: RequestOptions) =>
    employerApi.patch<EmployerInterviewResponse>(`/interviews/${interviewId}`, input, options);

export const listEmployerInterviews = (options?: RequestOptions) => employerApi.get<EmployerInterviewPage>('/interviews', options);
export const loadInterviewCalendar = (options?: RequestOptions) => employerApi.get<InterviewCalendarResponse>('/interviews/calendar', options);
export const loadInterviewHistory = (interviewId: number, options?: RequestOptions) =>
    employerApi.get<InterviewHistoryPage>(`/interviews/${interviewId}/history`, options);
