import type { IconName } from '@/components/icons/registry';
import defaultOrder from '../../../../../database/data/pages/job-details.json';

const catalog = {
    responsibilities: { label: 'jobs.detail.responsibilities', icon: 'jobs' },
    requirements: { label: 'jobs.detail.requirements', icon: 'verification' },
    preferred: { label: 'jobs.detail.preferred', icon: 'star' },
    certificates: { label: 'jobs.detail.certificates', icon: 'document' },
    skills: { label: 'common.ui.skills', icon: 'skills' },
    education: { label: 'jobForm.ui.education-level', icon: 'education' },
    languages: { label: 'candidate.records.section.languages', icon: 'languages' },
    conditions: { label: 'jobs.detail.workConditions', icon: 'settings' },
    benefits: { label: 'company.public.field.benefits', icon: 'heart' },
    schedule: { label: 'jobForm.ui.work-schedule', icon: 'calendar' },
    'work-format': { label: 'jobForm.ui.work-format', icon: 'remote' },
    location: { label: 'jobs.detail.workplace', icon: 'location' },
    'hiring-process': { label: 'editor.hiringProcess', icon: 'candidates' },
    contacts: { label: 'jobs.detail.contacts', icon: 'phone' },
    company: { label: 'platform_sections.company', icon: 'companies' },
} as const satisfies Record<string, { label: string; icon: IconName }>;

export type JobSectionKey = keyof typeof catalog;
export type JobSection = { key: JobSectionKey; id: string; label: string; icon: IconName };

export function isJobSection(key: string): key is JobSectionKey {
    return typeof key === 'string' && Object.hasOwn(catalog, key);
}

// Сервер выбирает только известные слоты. Пустой список скрывает все необязательные секции.
export function buildJobSections(order: readonly string[] = defaultOrder): JobSection[] {
    if (!Array.isArray(order)) return [];
    return Array.from(new Set(order)).filter(isJobSection).map(key => ({
        key, ...catalog[key], id: key === 'languages' ? 'job-language-requirements' : 'job-' + key,
    }));
}

export const sectionLabel = (key: string) => isJobSection(key) ? catalog[key].label : 'platform_sections.fields.section';
export const sectionIcon = (key: string) => isJobSection(key) ? catalog[key].icon : 'document';
