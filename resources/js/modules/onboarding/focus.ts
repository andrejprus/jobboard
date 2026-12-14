const focusTargets = {
    salary: { name: 'candidate.preferences', id: 'expected_salary_min' },
    identity: { name: 'employer.company', id: 'company-details' },
    office: { name: 'employer.company', id: 'company-location' },
    legal: { name: 'employer.company', id: 'company-legal-details' },
    industry: { name: 'employer.company', id: 'company-industry' },
    size: { name: 'employer.company', id: 'company-size' },
    media: { name: 'employer.company', id: 'company-media-uploads' },
    description: { name: 'employer.company', id: 'company-public-profile' },
    verification: { name: 'employer.company', id: 'company-verification-documents' },
} as const;

export type FocusTarget = keyof typeof focusTargets;

export function onboardingFocus(routeName: unknown, focus: unknown): string | undefined {
    if (typeof focus !== 'string' || !Object.hasOwn(focusTargets, focus)) return;
    const target = focusTargets[focus as FocusTarget];
    return target.name === routeName ? target.id : undefined;
}
