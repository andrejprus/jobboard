import type { IconName } from '@/components/icons/registry';

type AppFeature = {
    id: string;
    icon: IconName;
    route: string;
    titleKey: string;
    descriptionKey: string;
};

export const appFeatures: AppFeature[] = [
    {
        id: 'find-work',
        route: 'jobs',
        icon: 'jobs',
        titleKey: 'public.app.features.jobsTitle',
        descriptionKey: 'public.app.features.jobsText',
    },
    {
        id: 'explore-companies',
        route: 'companies',
        icon: 'companies',
        titleKey: 'public.app.features.companiesTitle',
        descriptionKey: 'public.app.features.companiesText',
    },
    {
        id: 'candidate-workspace',
        route: 'register-candidate',
        icon: 'profile',
        titleKey: 'public.app.features.candidateTitle',
        descriptionKey: 'public.app.features.candidateText',
    },
    {
        id: 'employer-tools',
        route: 'register-employer',
        icon: 'briefcase',
        titleKey: 'public.app.features.employerTitle',
        descriptionKey: 'public.app.features.employerText',
    },
];
