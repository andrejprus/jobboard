import * as apiRoutes from '@/generated/apiRoutes';
import { candidateApi } from '@/api/candidate';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';
import type { CandidateInterviewPage, CandidateInterviewResponse, EmployerInterviewPage, EmployerInterviewResponse,
    InterviewCalendarResponse, InterviewHistoryPage, InterviewResponseInput, ScheduleInterviewInput, UpdateInterviewInput } from '@/types/openapi.generated';

export const answerInterview = (interviewId: string | number, input: InterviewResponseInput, options?: RequestOptions) =>
    candidateApi.patch<CandidateInterviewResponse>(apiRoutes.audienceCandidateInterviewsRespond(interviewId), input, options);

export const listCandidateInterviews = (...request: [options?: RequestOptions]) =>
    candidateApi.get<CandidateInterviewPage>(apiRoutes.audienceCandidateInterviewsIndex(), ...request);

export const scheduleInterview = (input: ScheduleInterviewInput, options?: RequestOptions) =>
    employerApi.post<EmployerInterviewResponse>(apiRoutes.audienceEmployerInterviewsStore(), input, options);

export const updateInterview = (interviewId: string | number, input: UpdateInterviewInput, options?: RequestOptions) =>
    employerApi.patch<EmployerInterviewResponse>(apiRoutes.audienceEmployerInterviewsUpdate(interviewId), input, options);

export const listEmployerInterviews = (options?: RequestOptions) => employerApi.get<EmployerInterviewPage>(apiRoutes.audienceEmployerInterviewsIndex(), options);
export const loadInterviewCalendar = (options?: RequestOptions) => employerApi.get<InterviewCalendarResponse>(apiRoutes.audienceEmployerInterviewsCalendar(), options);
export const loadInterviewHistory = (interviewId: number, options?: RequestOptions) =>
    employerApi.get<InterviewHistoryPage>(apiRoutes.audienceEmployerInterviewsHistory(interviewId), options);
