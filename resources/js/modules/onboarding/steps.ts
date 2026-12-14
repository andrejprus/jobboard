import type { IconName } from '@/components/icons/registry';
import type { RouteLocationRaw } from 'vue-router';
import type { OnboardingStep } from './api';
import type { FocusTarget } from './focus';
type StepDestination = { name: string; section?: string; focus?: FocusTarget };
type Step = { icon: IconName; help?: string; title: string; to: StepDestination };

export const onboardingSteps: Record<OnboardingStep, Step> = {
    identity: { icon: 'profile', title: 'candidate.profile.section.identity', to: { name: 'candidate.profile' } },
    profession: { icon: 'briefcase', title: 'candidate.profile.mainProfession', to: { name: 'candidate.profile', section: 'professional' } },
    skills: { icon: 'skills', title: 'candidate.profile.section.skills', to: { name: 'candidate.profile', section: 'skill' } },
    location: { icon: 'location', title: 'common.ui.location', to: { name: 'candidate.profile', section: 'location' } },
    preferences: { icon: 'settings', title: 'navigation.candidate.preferences', to: { name: 'candidate.preferences' } },
    salary: { icon: 'salary', title: 'candidate.ui.expected-salary', to: { name: 'candidate.preferences', focus: 'salary' } },
    resume: { icon: 'resume', help: 'home.guides.resumeText', title: 'navigation.candidate.resumes', to: { name: 'candidate.resumes' } },
    privacy: { icon: 'privacy', help: 'onboarding.privacyHelp', title: 'navigation.candidate.privacy', to: { name: 'candidate.privacy' } },
    company: { icon: 'companies', help: 'employer.company.intro', title: 'company.editor.publicIdentity', to: { name: 'employer.company', focus: 'identity' } },
    legal: { icon: 'lucide:landmark', help: 'onboarding.help.legal', title: 'auth.companyDetails', to: { name: 'employer.company', focus: 'legal' } },
    office: { icon: 'location', help: 'onboarding.help.office', title: 'common.ui.location', to: { name: 'employer.company', focus: 'office' } },
    industry: { icon: 'lucide:factory', help: 'onboarding.help.industry', title: 'company.editor.field.industry', to: { name: 'employer.company', focus: 'industry' } },
    size: { icon: 'lucide:users-round', help: 'onboarding.help.size', title: 'company.editor.field.size', to: { name: 'employer.company', focus: 'size' } },
    logo: { icon: 'photo', help: 'onboarding.help.logo', title: 'company.editor.uploadLogo', to: { name: 'employer.company', focus: 'media' } },
    description: { icon: 'document', help: 'onboarding.help.description', title: 'company.editor.field.description', to: { name: 'employer.company', focus: 'description' } },
    team: { icon: 'candidates', help: 'employer.pages.team.description', title: 'navigation.employer.team', to: { name: 'employer.team' } },
    verification: { icon: 'verification', help: 'onboarding.verificationHelp', title: 'common.ui.verification-documents', to: { name: 'employer.company', focus: 'verification' } },
    vacancy: { icon: 'jobs', help: 'home.guides.jobText', title: 'onboarding.firstVacancy', to: { name: 'employer.jobs.new' } },
};

export function destination(step: OnboardingStep, companyId?: number | null, resolved = false): RouteLocationRaw {
    const { name, section, focus } = onboardingSteps[step].to;
    return {
        name: step === 'vacancy' && resolved ? 'employer.jobs' : name,
        query: { setup: '1', section, focus, company_id: companyId ?? undefined },
    };
}
