import { ApplicationStatus } from '@/generated/enums';

export function isFinalStage(stage) {
    return [ApplicationStatus.Hired, ApplicationStatus.Closed, ApplicationStatus.Rejected].includes(stage?.public_status);
}

export function stageConfirmation(t, application, stage) {
    if (!isFinalStage(stage)) return null;
    return () => ({
        title: t('employer.ui.update-stage') + ' · ' + stage.name,
        description: [
            application.candidate.name, application.job.title,
            t('enums.application_status.' + stage.public_status + '.label', stage.name),
            t('confirmation.hiring.finalStage'),
        ].join(' · '),
        confirmLabel: t('employer.ui.update-stage'),
        confirmIcon: 'ats',
        variant: stage.public_status === ApplicationStatus.Hired ? 'primary' : 'danger',
    });
}
