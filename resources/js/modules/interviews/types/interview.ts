import type { InterviewFormat, InterviewResponse, InterviewStatus } from '@/generated/enums';

export interface InterviewSchedule {
    format: InterviewFormat;
    starts_at: string;
    ends_at: string;
    organizer_id?: number | null;
    location?: string | null;
    contact?: string | null;
    instructions?: string | null;
    instructions_document?: Record<string, unknown> | null;
}

export type InterviewUpdate = InterviewSchedule | {
    status: typeof InterviewStatus.Cancelled | typeof InterviewStatus.Completed;
};

export type InterviewAnswer = {
    status: typeof InterviewResponse.Accepted | typeof InterviewResponse.Declined;
} | {
    status: typeof InterviewResponse.RescheduleRequested;
    proposed_at: string;
};

export interface Interview extends InterviewSchedule {
    id: number;
    application_id: number;
    status: InterviewStatus;
    proposed_at: string | null;
    job: { id: number; title: string } | null;
    company: { id: number; name: string } | null;
}
