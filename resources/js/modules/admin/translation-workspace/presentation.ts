const statusTones: Readonly<Record<string, string>> = {
    missing: 'warning',
    draft: 'neutral',
    machine_translated: 'info',
    needs_review: 'warning',
    approved: 'info',
    published: 'success',
    outdated: 'warning',
    rejected: 'danger',
};

export const statusCodes = Object.keys(statusTones);
export const statusTone = (value: string) => statusTones[value] ?? 'neutral';
