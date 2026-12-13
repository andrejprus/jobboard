import { pagePath } from '../../router/pagePath.ts';
import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes';
import changelogCopy from '@/localization/fixed/changelog.lt.json';
import { legalDocuments, publicLinks } from './nav';

export const faqLink = { to: pagePath('faq'), labelKey: 'navigation.footer.help', icon: 'help' as const } as const;
export const helpLink = { to: pagePath('help'), labelKey: 'navigation.footer.helpCenter', icon: 'messages' as const } as const;
export const reportLink = { to: pagePath('report-content'), labelKey: 'navigation.footer.reportContent', icon: 'flag' as const } as const;
export const cookieLink = { to: pagePath('cookies'), labelKey: 'navigation.footer.cookieSettings', icon: 'settings' as const } as const;
export const accessibilityLink = { to: pagePath('accessibility'), labelKey: 'navigation.footer.accessibilityStatement', icon: 'lucide:accessibility' as const } as const;

export const publicHelp = [
    helpLink,
    faqLink,
    reportLink,
    { to: pagePath('home') + '?section=candidate', labelKey: 'navigation.footer.candidates', icon: 'candidates' as const },
    { to: pagePath('home') + '?section=employer', labelKey: 'navigation.footer.employers', icon: 'companies' as const },
] as const;

export const publicDiscoveryLinks = Object.values(discoveryRoots).map(({ path, label }) => ({ to: path, labelKey: label, icon: path === pagePath('job-locations') ? 'location' as const : 'category' as const }));
export const changelogLink = { to: pagePath('changelog'), label: changelogCopy.title, lang: 'lt' } as const;

export const footerGroups = [
    { labelKey: 'navigation.footer.findWork', links: [publicLinks.jobs, publicLinks.companies, ...publicDiscoveryLinks,
        { to: pagePath('jobs-in-europe'), labelKey: 'jobs.europe.title', icon: 'website' as const }] },
    { labelKey: 'navigation.footer.support', links: [...publicHelp, publicLinks.contact] },
    { labelKey: 'navigation.footer.aboutPlatform', links: [publicLinks.about, ...legalDocuments, cookieLink, accessibilityLink] },
] as const;
