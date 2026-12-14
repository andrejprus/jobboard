import type { IconName } from '@/components/icons/registry';

const labels: Readonly<Record<string, string>> = {
    responsibilities: 'jobs.detail.responsibilities',
    requirements: 'jobs.detail.requirements',
    preferred: 'jobs.detail.preferred',
    certificates: 'jobs.detail.certificates',
    skills: 'common.ui.skills',
    education: 'jobForm.ui.education-level',
    languages: 'candidate.records.section.languages',
    conditions: 'jobs.detail.workConditions',
    benefits: 'company.public.field.benefits',
    schedule: 'jobForm.ui.work-schedule',
    'work-format': 'jobForm.ui.work-format',
    location: 'jobs.detail.workplace',
    'hiring-process': 'editor.hiringProcess',
    contacts: 'jobs.detail.contacts',
    company: 'platform_sections.company',
};

const icons: Readonly<Record<string, IconName>> = {
    responsibilities: 'jobs', requirements: 'verification', preferred: 'star', certificates: 'document',
    skills: 'skills', education: 'education', languages: 'languages', conditions: 'settings', benefits: 'heart',
    schedule: 'calendar', 'work-format': 'remote', location: 'location', 'hiring-process': 'candidates',
    contacts: 'phone', company: 'companies',
};

export const sectionLabel = (key: string) => labels[key] ?? 'platform_sections.fields.section';
export const sectionIcon = (key: string) => icons[key] ?? 'document';
