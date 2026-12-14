import type { Breadcrumb } from '@/components/navigation/pageBreadcrumbs';
import type { IconName } from '@/components/icons/registry';
import { accessibilityLink, changelogLink, cookieLink, faqLink, helpLink, reportLink } from './footerLinks';
import { guestLinks, legalDocuments, publicLinks } from './nav';

type Translate = (key: string) => string;
type Link = { labelKey: string; icon: IconName; parent?: string };

const links: Record<string, Link> = {
    ...publicLinks,
    ...guestLinks,
    ...Object.fromEntries(legalDocuments.map(item => [item.slug, item])),
    'job-locations': publicLinks.locations,
    'job-locations-detail': publicLinks.locations,
    'job-categories': { labelKey: 'jobs.discovery.categories', icon: 'category' },
    'job-categories-detail': { labelKey: 'jobs.discovery.categories', icon: 'category' },
    'jobs-in-europe': { parent: 'jobs', labelKey: 'jobs.europe.title', icon: 'website' },
    'job-details': { labelKey: 'common.ui.vacancy', icon: 'jobs' },
    'company-details': { parent: 'companies', labelKey: 'components.loading', icon: 'companies' },
    'candidate-public': { labelKey: 'common.ui.candidate', icon: 'candidate' },
    'mobile-app': { labelKey: 'navigation.footer.mobile', icon: 'smartphone' },
    help: helpLink,
    faq: { ...faqLink, parent: 'help' },
    'report-content': { ...reportLink, parent: 'help' },
    cookies: cookieLink,
    accessibility: accessibilityLink,
    'company-invitation': { labelKey: 'employer.team.invitationTitle', icon: 'email' },
    'register-candidate': { parent: 'register', labelKey: 'auth.candidateTitle', icon: 'candidate' },
    'register-employer': { parent: 'register', labelKey: 'auth.employerTitle', icon: 'companies' },
    'forgot-password': { parent: 'login', labelKey: 'auth.resetTitle', icon: 'password' },
    'reset-password': { parent: 'login', labelKey: 'auth.newPasswordTitle', icon: 'password' },
    'verify-email': { labelKey: 'auth.verifyEmail', icon: 'email' },
    'email-verified': { labelKey: 'auth.verifyEmail', icon: 'email' },
    'account-sessions': { labelKey: 'auth.browserSessions', icon: 'lucide:laptop' },
    'account-security': { labelKey: 'auth.factor.security', icon: 'security' },
    'not-found': { labelKey: 'errors.notFound.title', icon: 'error' },
};

export function publicBreadcrumbs(name: string, t: Translate, lang?: string): Breadcrumb[] {
    const item = (route: string, link: Link): Breadcrumb => ({
        label: t(link.labelKey),
        icon: link.icon,
        to: { name: route, query: lang ? { lang } : {} },
    });
    const home = item('home', links.home);
    if (name === 'home') return [home];
    if (name === 'changelog') return [home, { label: changelogLink.label, lang: changelogLink.lang, icon: 'history' }];
    const current = links[name] ?? links['not-found'];
    const parents = current.parent ? [item(current.parent, links[current.parent])] : [];
    return [home, ...parents, { label: t(current.labelKey), icon: current.icon }];
}
