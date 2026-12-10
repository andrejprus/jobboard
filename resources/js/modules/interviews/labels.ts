import { InterviewFormat, InterviewStatus, InterviewType } from '@/generated/enums';

const formatKeys: Record<InterviewFormat, string> = {
    [InterviewFormat.Remote]: 'employer.ui.remote',
    [InterviewFormat.Onsite]: 'employer.ui.on-site',
    [InterviewFormat.Phone]: 'employer.ui.phone',
};

export function interviewFormatKey(format: InterviewFormat): string {
    return formatKeys[format];
}

const typeKeys: Record<InterviewType, string> = {
    [InterviewType.Online]: 'enums.interview_type.online.label',
    [InterviewType.Phone]: 'enums.interview_type.phone.label',
    [InterviewType.Onsite]: 'enums.interview_type.onsite.label',
};

export function interviewTypeKey(type: InterviewType | null | undefined, format?: InterviewFormat): string {
    if (type) return typeKeys[type];
    return format ? interviewFormatKey(format) : '';
}

export function interviewStatusKey(status: InterviewStatus): string {
    return status === InterviewStatus.Completed ? 'common.status.completed' : `candidate.status.${status}`;
}
