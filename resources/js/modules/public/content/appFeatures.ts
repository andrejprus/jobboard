import type { IconName } from '@/components/icons/registry';

type AppFeature = {
    id: string;
    icon: IconName;
    titleKey: string;
    descriptionKey: string;
};

export const appFeatures: AppFeature[] = [
    {
        id: 'find-work',
        icon: 'jobs',
        titleKey: 'public.app.features.jobsTitle',
        descriptionKey: 'public.app.features.jobsText',
    },
    {
        id: 'explore-companies',
        icon: 'companies',
        titleKey: 'public.app.features.companiesTitle',
        descriptionKey: 'public.app.features.companiesText',
    },
    {
        id: 'candidate-workspace',
        icon: 'profile',
        titleKey: 'public.app.features.candidateTitle',
        descriptionKey: 'public.app.features.candidateText',
    },
    {
        id: 'employer-tools',
        icon: 'briefcase',
        titleKey: 'public.app.features.employerTitle',
        descriptionKey: 'public.app.features.employerText',
    },
    {
        id: 'local-language',
        icon: 'website',
        titleKey: 'public.app.features.languageTitle',
        descriptionKey: 'public.app.features.languageText',
    },
];
