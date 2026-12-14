import { ProfileAudience } from '@/generated/enums';

// An application and employer verification are independent, not successive levels.
// Only describe potential changes here. CandidateVisibility enforces real access.
const employers = ['company', 'verified', 'applied', 'verifiedApplied'];
const audiences = {
    [ProfileAudience.Public]: ['guest', ...employers],
    [ProfileAudience.LegacyEmployers]: employers,
    [ProfileAudience.VerifiedEmployers]: ['verified', 'verifiedApplied'],
    [ProfileAudience.ApplicationsOnly]: ['applied', 'verifiedApplied'],
    [ProfileAudience.Private]: [],
};

function fieldAudience(settings, field) {
    const configured = audiences[settings.field_visibility[field]];
    if (configured) return configured;
    switch (field) {
        case 'email': return settings.show_contact_to_employers ? employers : [];
        case 'phone': return settings.visible_contacts.includes('phone') ? employers : [];
        case 'work_history': return settings.show_work_history === false ? [] : audiences[ProfileAudience.Public];
        case 'resume':
        case 'salary_expectations': return employers;
        case 'job_search_status': return [];
        default: return audiences[ProfileAudience.Public];
    }
}

function audienceFor(settings, field) {
    const profile = audiences[settings.profile_audience] ?? [];
    if (!field) return profile;
    const viewers = fieldAudience(settings, field);
    return profile.filter((viewer) => viewers.includes(viewer));
}

export function visibilityChanges(previous, current, fields, links, t) {
    if (!previous || current.profile_audience === ProfileAudience.Private) return [];
    const groups = new Map();
    function include(label, viewers, before) {
        if (!viewers.some((viewer) => !before.includes(viewer))) return;
        const audience = viewers.includes('guest') ? t('settings.privacy.audience.public')
            : viewers.includes('company') ? t('candidate.records.visibility.employers')
            : [!viewers.includes('applied') && t('settings.privacy.audience.verified'),
                !viewers.includes('verified') && t('settings.privacy.audience.applications')].filter(Boolean).join(' + ');
        if (!groups.has(audience)) groups.set(audience, new Set());
        groups.get(audience).add(t(label));
    }
    include('settings.ui.profile-audience', audienceFor(current), audienceFor(previous));
    for (const [field, label] of Object.entries(fields)) {
        include(label, audienceFor(current, field), audienceFor(previous, field));
    }
    function contactAudience(settings, key) {
        if (key === 'portfolio' && settings.field_visibility.portfolio !== ProfileAudience.Inherit) return audienceFor(settings, key);
        return settings.visible_contacts.includes(key) ? audienceFor(settings).filter((viewer) => viewer !== 'guest') : [];
    }
    for (const { key, labelKey } of links) {
        include(labelKey, contactAudience(current, key), contactAudience(previous, key));
    }

    return Array.from(groups, ([audience, labels]) => [audience, [...labels].join(', ')].join(' — '));
}
