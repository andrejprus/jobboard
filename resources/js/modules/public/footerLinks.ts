import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes';
import changelogCopy from '@/localization/fixed/changelog.lt.json';
import { legalDocuments, publicLinks } from './nav';

export const faqLink = { to: '/faq', labelKey: 'navigation.footer.help', icon: 'help' as const } as const;
export const helpLink = { to: '/help', labelKey: 'navigation.footer.helpCenter', icon: 'messages' as const } as const;
export const reportLink = { to: '/report-content', labelKey: 'navigation.footer.reportContent', icon: 'flag' as const } as const;
export const cookieLink = { to: '/cookies', labelKey: 'navigation.footer.cookieSettings', icon: 'settings' as const } as const;
export const accessibilityLink = { to: '/accessibility', labelKey: 'navigation.footer.accessibilityStatement', icon: 'tabler:accessible' as const } as const;

export const publicHelp = [
    helpLink,
    faqLink,
    reportLink,
    { to: '/?section=candidate', labelKey: 'navigation.footer.candidates', icon: 'candidates' as const },
    { to: '/?section=employer', labelKey: 'navigation.footer.employers', icon: 'companies' as const },
] as const;

export const publicDiscoveryLinks = Object.values(discoveryRoots).map(({ path, label }) => ({ to: path, labelKey: label, icon: path === '/job-locations' ? 'location' as const : 'category' as const }));
export const changelogLink = { to: '/changelog', label: changelogCopy.title, lang: 'lt' } as const;

export const footerGroups = [
    { labelKey: 'navigation.footer.findWork', links: [publicLinks.jobs, publicLinks.companies, ...publicDiscoveryLinks] },
    { labelKey: 'navigation.footer.support', links: [...publicHelp, publicLinks.contact] },
    { labelKey: 'navigation.footer.aboutPlatform', links: [publicLinks.about, ...legalDocuments, cookieLink, accessibilityLink] },
] as const;
