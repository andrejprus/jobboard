const field = (key, label, type = 'text', options = {}) => ({ key, label, type, ...options });
const reference = (key, label, catalog, options) => field(key, label, 'reference', { catalog, ...options });
const localized = (key, labelKey, type, options) => field(key, null, type, { labelKey, ...options });
const recordDescription = (labelKey) => localized('description', labelKey, 'rich-text', {
    maxlength: 5000, descriptionKey: 'candidate.profile.maxCharacters',
});
const profileUrl = (key, labelKey, domain) => localized(key, labelKey, 'url', {
    maxlength: 2000, domain,
    descriptionKey: domain ? 'candidate.profile.linkDomain' : undefined,
});
const languageLevel = (key, labelKey, required = false) => reference(key, null, 'language_levels', {
    labelKey, required, valueKey: 'code', allowLegacy: true,
    mapValue: (code) => code === 'native' ? code : code.toUpperCase(),
});

export const identitySections = {
    identity: 'candidate.profile.section.identity',
    professional: 'candidate.profile.section.professional',
    contact: 'candidate.profile.section.contact',
    location: 'candidate.profile.section.location',
};

export const identityFields = {
    identity: [
        localized('first_name', 'candidate.profile.firstName', 'text', { maxlength: 100, autocomplete: 'given-name' }),
        localized('last_name', 'candidate.profile.lastName', 'text', { maxlength: 100, autocomplete: 'family-name' }),
    ],
    professional: [
        localized('headline', 'candidate.profile.headline', 'text', { maxlength: 150 }),
        localized('professional_summary', 'candidate.profile.summary', 'rich-text', { maxlength: 5000, descriptionKey: 'candidate.profile.maxCharacters' }),
        localized('profession', 'candidate.profile.mainProfession', 'text', { maxlength: 150 }),
        localized('specialization', 'candidate.profile.specialization', 'text', { maxlength: 150 }),
        reference('profession_code', null, 'professions', {
            labelKey: 'candidate.profile.professionCatalogLabel', valueKey: 'code', allowLegacy: true,
        }),
        localized('additional_professions', 'candidate.profile.additionalProfessions', 'tags'),
        localized('qualification', 'candidate.profile.qualification', 'text', { maxlength: 100 }),
        field('additional_profession_codes', null, 'reference-multi', {
            labelKey: 'candidate.profile.additionalProfessionsCatalogLabel', catalog: 'professions', valueKey: 'code', allowLegacy: true,
        }),
        reference('experience_level_code', null, 'experience_levels', {
            labelKey: 'candidate.profile.experienceLevelLabel', valueKey: 'code', allowLegacy: true,
        }),
        localized('experience_years', 'candidate.profile.yearsOfExperience', 'number', { min: 0, max: 100 }),
        localized('technologies', 'candidate.profile.technologies', 'tags'), localized('industries', 'candidate.profile.industries', 'tags'),
        field('industry_ids', null, 'reference-multi', {
            labelKey: 'candidate.profile.industryCatalogLabel', catalog: 'industries', allowLegacy: true,
        }),
        localized('achievements', 'candidate.profile.achievements', 'rich-text', { maxlength: 4000 }),
        localized('recommendations', 'candidate.profile.recommendations', 'rich-text', { maxlength: 4000 }),
    ],
    contact: [
        localized('contact_email', 'candidate.profile.contactEmail', 'email', { maxlength: 254, autocomplete: 'email' }),
        localized('phone', 'candidate.profile.phone', 'phone', { descriptionKey: 'candidate.profile.phoneHint', autocomplete: 'tel' }),
        profileUrl('website_url', 'candidate.profile.website'), profileUrl('portfolio_url', 'candidate.profile.portfolioWebsite'),
        profileUrl('linkedin_url', 'candidate.profile.linkedin', 'linkedin.com'), profileUrl('github_url', 'candidate.profile.github', 'github.com'),
        profileUrl('gitlab_url', 'candidate.profile.gitlab', 'gitlab.com'), profileUrl('behance', 'candidate.profile.behance', 'behance.net'),
        profileUrl('dribbble', 'candidate.profile.dribbble', 'dribbble.com'),
        localized('additional_professional_links', 'candidate.profile.additionalLinks', 'tags', {
            maxTags: 10, maxlength: 2000, descriptionKey: 'candidate.profile.linksHint',
        }),
    ],
    location: [
        localized('location', 'common.ui.location', 'location'),
        localized('preferred_locale', 'candidate.settings.preferredLanguage', 'managed-language'),
    ],
};

export const legacyExperienceAchievements = localized('achievements', 'candidate.profile.achievements', 'rich-text', { maxlength: 5000 });

export const experienceFields = [
    localized('company_name', 'candidate.experience.company', 'text', { maxlength: 150, required: true }),
    localized('job_title', 'candidate.experience.jobTitle', 'text', { maxlength: 150, required: true }),
    reference('position_code', null, 'positions', {
        labelKey: 'candidate.profile.positionCatalogLabel', valueKey: 'code', allowLegacy: true,
    }),
    reference('employment_type', null, 'employment_types', { labelKey: 'candidate.profile.employmentType', allowLegacy: true }),
    localized('location', 'candidate.experience.location', 'location'),
    localized('start_date', 'candidate.experience.start', 'date', { required: true }),
    localized('currently_working', 'candidate.experience.current', 'checkbox'),
    localized('end_date', 'candidate.experience.end', 'date', { hiddenWhen: 'currently_working', minFrom: 'start_date' }),
    localized('description', 'candidate.profile.description', 'rich-text', { maxlength: 5000, descriptionKey: 'candidate.profile.maxCharacters' }),
    localized('responsibilities', 'candidate.profile.responsibilities', 'rich-text', { maxlength: 5000 }),
    localized('achievement_items', 'candidate.profile.achievements', 'text-list', { descriptionKey: 'candidate.experience.achievementsHint' }),
    localized('technologies', 'candidate.profile.technologies', 'tags'),
    localized('skills', 'components.ui.professional-skills', 'skills'),
];

export function narrativeLengthErrors(fields, values, translate) {
    const errors = {};
    for (const { key, type, maxlength } of fields) {
        const value = values[key];
        if (type === 'rich-text' && Number.isInteger(maxlength) && typeof value === 'string' && Array.from(value).length > maxlength) {
            errors[key] = [translate('candidate.profile.maxCharacters', undefined, { limit: maxlength })];
        }
    }

    return errors;
}

export const educationFields = [
    localized('institution_name', 'candidate.records.fields.institution', 'text', { maxlength: 200, required: true }),
    localized('degree', 'candidate.profile.degreeTitle', 'text', { maxlength: 150 }),
    reference('education_level_code', null, 'education_levels', {
        labelKey: 'candidate.profile.educationLevelLabel', valueKey: 'code', allowLegacy: true,
    }),
    localized('field_of_study', 'candidate.records.fields.fieldOfStudy', 'text', { maxlength: 150 }),
    localized('qualification', 'candidate.records.fields.qualification', 'text', { maxlength: 150 }),
    localized('location', 'common.ui.location', 'location'),
    localized('start_date', 'candidate.experience.start', 'date'),
    localized('currently_studying', 'candidate.records.fields.currentlyStudying', 'checkbox'),
    localized('end_date', 'candidate.experience.end', 'date', { hiddenWhen: 'currently_studying', minFrom: 'start_date' }),
    localized('language_code', 'candidate.profile.instructionLanguage', 'language'),
    recordDescription('candidate.profile.description'),
];

export const certificateFields = [
    localized('name', 'candidate.records.fields.certificateName', 'text', { maxlength: 150, required: true }),
    localized('issuer', 'candidate.records.fields.issuer', 'text', { maxlength: 150, required: true }),
    localized('issue_date', 'candidate.records.fields.issueDate', 'date'),
    localized('does_not_expire', 'candidate.records.doesNotExpire', 'checkbox'),
    localized('expiration_date', 'candidate.records.fields.expirationDate', 'date', { hiddenWhen: 'does_not_expire', minFrom: 'issue_date' }),
    localized('credential_id', 'candidate.records.fields.credentialId', 'text', { maxlength: 150 }),
    profileUrl('credential_url', 'candidate.records.fields.credentialUrl'),
    localized('certificate_file', 'candidate.records.fields.certificateFile', 'file', { accept: '.pdf,.jpg,.jpeg,.png,.webp' }),
];

export const skillFields = [
    localized('skill_id', 'components.ui.professional-skills', 'skill', { required: true }),
    localized('proficiency_level', 'candidate.records.fields.proficiency', 'choices', { allowLegacy: true, options: [
        { value: 'beginner', labelKey: 'candidate.records.fields.beginner' }, { value: 'intermediate', labelKey: 'candidate.records.fields.intermediate' },
        { value: 'advanced', labelKey: 'candidate.records.fields.advanced' }, { value: 'expert', labelKey: 'candidate.records.fields.expert' },
    ] }),
    localized('years_of_experience', 'candidate.profile.yearsOfExperience', 'number', { min: 0, max: 100 }),
    localized('last_used_at', 'candidate.records.fields.lastUsed', 'date'),
    localized('related_certifications', 'candidate.records.fields.supportingCertificates', 'evidence', { entryType: 'certificate', multiple: true }),
    localized('related_portfolio_items', 'candidate.records.fields.supportingProjects', 'evidence', { entryType: 'portfolio', multiple: true }),
    profileUrl('proof_url', 'candidate.records.fields.proofUrl'),
];

export const languageFields = [
    localized('language_code', 'candidate.profile.occupationLanguage', 'language', { required: true }),
    languageLevel('proficiency_level', 'candidate.profile.overallLanguageLevel', true),
    languageLevel('speaking_level', 'candidate.profile.speakingLevel'),
    languageLevel('writing_level', 'candidate.profile.writingLevel'),
    languageLevel('reading_level', 'candidate.profile.readingLevel'),
    languageLevel('listening_level', 'candidate.profile.listeningLevel'),
    localized('certified', 'candidate.records.fields.certified', 'checkbox'),
    localized('certificate_id', 'candidate.records.fields.linkedCertificate', 'evidence', { entryType: 'certificate' }),
];

export const portfolioFields = [
    localized('title', 'candidate.records.fields.projectTitle', 'text', { maxlength: 150, required: true }),
    recordDescription('candidate.records.fields.projectDescription'),
    profileUrl('project_url', 'candidate.ui.project-website'), profileUrl('repository_url', 'candidate.ui.repository'),
    localized('completed_at', 'candidate.records.fields.completedAt', 'date'),
    localized('visibility', 'candidate.records.fields.projectVisibility', 'choices', { required: true, options: [
        { value: 'private', labelKey: 'candidate.records.visibility.private' },
        { value: 'employers', labelKey: 'candidate.records.visibility.employers' },
        { value: 'public', labelKey: 'candidate.records.visibility.public' },
    ] }),
    localized('skills', 'components.ui.professional-skills', 'skills'),
    localized('image', 'candidate.records.fields.projectImage', 'image'),
    localized('attachments', 'candidate.records.fields.projectAttachments', 'file', { multiple: true, accept: '.pdf,.jpg,.jpeg,.png,.webp' }),
];
