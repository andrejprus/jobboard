import { InterviewStatus, InterviewType, type InterviewFormat } from '@/generated/enums';

export function interviewFormatKey(format: InterviewFormat): string {
    return `enums.interview_format.${format}.label`;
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
