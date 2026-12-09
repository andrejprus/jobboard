const field = (key, label, type = 'text', options = {}) => ({ key, label, type, ...options });
const text = (key, label, maxlength = 150, required = false) => field(key, label, 'text', { maxlength, required });
const long = (key, label, maxlength = 5000) => field(key, label, 'textarea', { maxlength });
const url = (key, label, description) => field(key, label, 'url', { maxlength: 2000, description });
const date = (key, label, required = false) => field(key, label, 'date', { required });
const flag = (key, label) => field(key, label, 'checkbox');
const reference = (key, label, catalog, options) => field(key, label, 'reference', { catalog, ...options });
const evidence = (key, label, entryType) => field(key, label, 'entry', { entryType });
const ceFr = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native'].map((value) => ({ value, label: value === 'native' ? 'Native speaker' : value }));

export const identityFields = {
    identity: [text('first_name', 'First name', 100), text('last_name', 'Last name', 100)],
    professional: [
        text('headline', 'Professional headline'), long('professional_summary', 'Professional summary'),
        text('profession', 'Main profession'), text('specialization', 'Specialization'),
        field('additional_professions', 'Additional professions', 'tags'), text('qualification', 'Qualification level'),
        field('experience_years', 'Years of professional experience', 'number', { min: 0, max: 100 }),
        field('technologies', 'Technologies', 'tags'), field('industries', 'Industries', 'tags'),
        long('achievements', 'Achievements', 4000), long('recommendations', 'Professional recommendations', 4000),
    ],
    contact: [
        field('contact_email', 'Professional email', 'email', { maxlength: 254 }),
        field('phone', 'International phone', 'phone', { description: 'Include the country calling code, for example +37060000000.' }),
        url('website', 'Personal website'), url('portfolio', 'Portfolio website'),
        url('linkedin', 'LinkedIn', 'Use a linkedin.com address.'), url('github', 'GitHub', 'Use a github.com address.'),
        url('gitlab', 'GitLab', 'Use a gitlab.com address.'), url('behance', 'Behance'), url('dribbble', 'Dribbble'),
        field('other_links', 'Additional professional links', 'tags', { maxTags: 10, maxlength: 2000, description: 'Enter an HTTP or HTTPS address for each link.' }),
    ],
    location: [
        field('location', 'Location', 'location'),
        field('timezone', 'Time zone', 'timezone'),
        field('preferred_locale', 'Preferred interface language', 'managed-language'),
    ],
};

export const experienceFields = [
    text('company_name', 'Company name', 150, true), text('job_title', 'Job title', 150, true),
    reference('employment_type_id', 'Employment type', 'employment_types'),
    field('location', 'Employment location', 'location'),
    date('start_date', 'Start date', true), flag('currently_working', 'I currently work here'),
    field('end_date', 'End date', 'date', { hiddenWhen: 'currently_working', minFrom: 'start_date' }),
    long('description', 'Description'), long('responsibilities', 'Responsibilities'), long('achievements', 'Achievements'),
    field('technologies', 'Technologies', 'tags'), field('skill_ids', 'Professional skills', 'skills'),
];

export const educationFields = [
    text('institution', 'Institution', 200, true),
    reference('degree', 'Degree or education level', 'education_levels', { valueKey: 'name', allowLegacy: true }),
    text('field_of_study', 'Field of study'), text('qualification', 'Qualification'),
    field('location', 'Study location', 'location'), date('start_date', 'Start date'), flag('currently_studying', 'I currently study here'),
    field('end_date', 'End date', 'date', { hiddenWhen: 'currently_studying', minFrom: 'start_date' }),
    field('language_code', 'Language of instruction', 'language'), long('description', 'Description'),
];

export const certificateFields = [
    text('name', 'Certificate name', 150, true), text('issuer', 'Issuing organization', 150, true),
    date('issue_date', 'Issue date'), flag('does_not_expire', 'This certificate does not expire'),
    field('expiration_date', 'Expiration date', 'date', { hiddenWhen: 'does_not_expire', minFrom: 'issue_date' }),
    text('credential_id', 'Credential ID'), url('credential_url', 'Credential verification URL'),
    field('document', 'Certificate document', 'file', { accept: '.pdf,.jpg,.jpeg,.png,.webp' }),
];

export const skillFields = [
    field('skill_id', 'Professional skill', 'skill', { required: true }),
    field('level', 'Proficiency', 'choices', { allowLegacy: true, options: [
        { value: 'beginner', label: 'Beginner' }, { value: 'intermediate', label: 'Intermediate' },
        { value: 'advanced', label: 'Advanced' }, { value: 'expert', label: 'Expert' },
    ] }),
    field('years_of_experience', 'Years of experience', 'number', { min: 0, max: 100 }),
    date('last_used_date', 'Last used'),
    evidence('certificate_id', 'Supporting certificate', 'certificate'),
    evidence('portfolio_id', 'Supporting portfolio project', 'portfolio'),
    url('proof_url', 'Other evidence link'),
];

export const languageFields = [
    field('language_code', 'Language', 'language', { required: true }),
    field('overall_level', 'Overall CEFR level', 'choices', { required: true, options: ceFr }),
    ...['speaking', 'writing', 'reading', 'listening'].map((name) => field(name, name.charAt(0).toUpperCase() + name.slice(1), 'choices', { options: ceFr })),
    flag('certified', 'Language certificate available'),
    evidence('certificate_id', 'Linked certificate', 'certificate'),
];

export const portfolioFields = [
    text('title', 'Project title', 150, true), long('description', 'Project description'),
    url('project_url', 'Project URL'), url('repository_url', 'Repository URL'),
    date('completed_at', 'Completed on'),
    field('visibility', 'Who can see this project', 'choices', { required: true, options: [
        { value: 'private', label: 'Only me' }, { value: 'employers', label: 'Employers who can see my profile' },
        { value: 'public', label: 'Everyone who can see my profile' },
    ] }),
    field('skill_ids', 'Skills used', 'skills'), field('image', 'Project image', 'image'),
    field('attachments', 'Project attachments', 'file', { multiple: true, accept: '.pdf,.jpg,.jpeg,.png,.webp' }),
];
