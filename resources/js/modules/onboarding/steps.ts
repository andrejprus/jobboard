import type { RouteLocationRaw } from 'vue-router';
import type { OnboardingStep } from './api';

const focusTargets = {
    salary: { name: 'candidate.preferences', id: 'expected_salary_min' },
    identity: { name: 'employer.company', id: 'company-details' },
    legal: { name: 'employer.company', id: 'company-legal-details' },
    industry: { name: 'employer.company', id: 'company-industry' },
    size: { name: 'employer.company', id: 'company-size' },
    media: { name: 'employer.company', id: 'company-media-uploads' },
    description: { name: 'employer.company', id: 'company-public-profile' },
    verification: { name: 'employer.company', id: 'company-verification-documents' },
} as const;

type FocusTarget = keyof typeof focusTargets;
type StepDestination = { name: string; section?: string; focus?: FocusTarget };
type Step = { title: string; to: StepDestination };

export const onboardingSteps: Record<OnboardingStep, Step> = {
    identity: { title: 'candidate.profile.section.identity', to: { name: 'candidate.profile' } },
    profession: { title: 'candidate.profile.mainProfession', to: { name: 'candidate.profile', section: 'professional' } },
    skills: { title: 'candidate.profile.section.skills', to: { name: 'candidate.profile', section: 'skill' } },
    location: { title: 'common.ui.location', to: { name: 'candidate.profile', section: 'location' } },
    preferences: { title: 'navigation.candidate.preferences', to: { name: 'candidate.preferences' } },
    salary: { title: 'candidate.ui.expected-salary', to: { name: 'candidate.preferences', focus: 'salary' } },
    resume: { title: 'navigation.candidate.resumes', to: { name: 'candidate.resumes' } },
    privacy: { title: 'navigation.candidate.privacy', to: { name: 'candidate.privacy' } },
    company: { title: 'company.editor.publicIdentity', to: { name: 'employer.company', focus: 'identity' } },
    legal: { title: 'auth.companyDetails', to: { name: 'employer.company', focus: 'legal' } },
    office: { title: 'common.ui.location', to: { name: 'employer.company', focus: 'legal' } },
    industry: { title: 'company.editor.field.industry', to: { name: 'employer.company', focus: 'industry' } },
    size: { title: 'company.editor.field.size', to: { name: 'employer.company', focus: 'size' } },
    logo: { title: 'company.editor.uploadLogo', to: { name: 'employer.company', focus: 'media' } },
    description: { title: 'company.editor.field.description', to: { name: 'employer.company', focus: 'description' } },
    team: { title: 'navigation.employer.team', to: { name: 'employer.team' } },
    verification: { title: 'common.ui.verification-documents', to: { name: 'employer.company', focus: 'verification' } },
    vacancy: { title: 'onboarding.firstVacancy', to: { name: 'employer.jobs.new' } },
};

export function onboardingFocus(routeName: unknown, focus: unknown): string | undefined {
    if (typeof focus !== 'string' || !Object.hasOwn(focusTargets, focus)) return;
    const target = focusTargets[focus as FocusTarget];
    return target.name === routeName ? target.id : undefined;
}

export function destination(step: OnboardingStep, companyId?: number | null, resolved = false): RouteLocationRaw {
    const { name, section, focus } = onboardingSteps[step].to;
    return {
        name: step === 'vacancy' && resolved ? 'employer.jobs' : name,
        query: { setup: '1', section, focus, company_id: companyId ?? undefined },
    };
}
