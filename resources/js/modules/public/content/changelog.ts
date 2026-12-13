import type { SemanticIconName } from '@/components/icons/registry';
import type copy from '@/localization/fixed/changelog.lt.json';

export type Section = keyof typeof copy.sections;
export type Change = { id: string; text: string; icon: string };
export type Result = { date: string; sections: { key: Section; entries: Change[] }[] };
export type Day = { date: string; sections: Partial<Record<Section, Change[]>> };
export const sectionIcons = {
    website: 'website', account: 'profile', jobSeekers: 'candidate', employers: 'companies',
    administrators: 'admin', translations: 'languages', maintenance: 'skills', mobile: 'smartphone',
} as const satisfies Record<Section, SemanticIconName>;
