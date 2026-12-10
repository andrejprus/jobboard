import { InterviewFormat, InterviewStatus } from '@/generated/enums';

const formatKeys: Record<InterviewFormat, string> = {
    [InterviewFormat.Remote]: 'employer.ui.remote',
    [InterviewFormat.Onsite]: 'employer.ui.on-site',
    [InterviewFormat.Phone]: 'employer.ui.phone',
};

export function interviewFormatKey(format: InterviewFormat): string {
    return formatKeys[format];
}

export function interviewStatusKey(status: InterviewStatus): string {
    return status === InterviewStatus.Completed ? 'common.status.completed' : `candidate.status.${status}`;
}
