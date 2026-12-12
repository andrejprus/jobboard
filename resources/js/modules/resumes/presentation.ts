import { ResumeVisibility } from '@/generated/enums';
import type { CandidateResumeVersion } from '@/types/openapi.generated';

export const resumeOccupationFields = [
    { field: 'profession_code', kind: 'professions', label: 'candidate.profile.professionCatalogLabel', icon: 'jobs' },
    { field: 'category_key', kind: 'categories', label: 'common.ui.professional-category', icon: 'category' },
    { field: 'subcategory_code', kind: 'subcategories', label: 'common.ui.subcategory', icon: 'category' },
] as const;

export type ResumeOccupation = Pick<CandidateResumeVersion, typeof resumeOccupationFields[number]['field']>;

export const resumeVisibilityLabels = {
    [ResumeVisibility.Private]: 'resumes.visibility.private',
    [ResumeVisibility.ApplicationsOnly]: 'resumes.visibility.applicationsOnly',
    [ResumeVisibility.Discoverable]: 'resumes.visibility.discoverable',
};
