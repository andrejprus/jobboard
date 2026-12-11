export const privacyFields = [
    'employees_count', 'salary_policy', 'company_contact_details', 'individual_employee_contacts',
    'headquarters_address', 'office_addresses', 'department_structure', 'public_team_members', 'certifications',
    'media_gallery', 'hiring_process', 'company_statistics', 'business_information',
];

export const cultureFields = [
    'vision', 'values', 'team_description', 'management_style_description', 'employee_development_description',
    'work_life_balance_description', 'inclusion_description', 'communication_description',
];

export const translationFields = [
    'tagline', 'short_description', 'description', 'mission', 'history', 'culture', 'work_conditions',
    'benefits', 'development', 'hiring_process', 'products_services', ...cultureFields,
    'career_development_description', 'compensation_description',
];

export const careerFlags = [
    'internships_available', 'apprenticeships_available', 'graduate_program_available', 'junior_positions_available',
    'career_change_support', 'mentorship_available', 'internal_training_available', 'management_training_available',
    'certification_support_available', 'internal_promotion_available', 'international_transfer_available',
];

export const basicFields = {
    short_name: ['text', 120],
    tagline: ['text', 150],
    company_type: ['select'],
    ownership_type_id: ['select'],
    ...Object.fromEntries(cultureFields.map((field) => [field, ['textarea', 10000]])),
    career_development_description: ['textarea', 10000],
    compensation_description: ['textarea', 10000],
};

export const legalFields = {
    registration_country_id: ['country'],
    legal_form_id: ['select'],
    parent_company_id: ['select'],
    registration_date: ['date'],
    license_expiration_date: ['date'],
    tax_number: ['text', 255],
    registration_authority: ['text', 255],
    authorized_representative: ['text', 255],
    registered_office: ['text', 255],
    company_group_name: ['text', 255],
    business_license_number: ['text', 255],
    legal_postal_code: ['text', 20],
};

export const officeFields = {
    name: ['text', 180],
    location_type: ['select'],
    geography: ['geography'],
    street: ['text', 180],
    building_number: ['text', 20],
    office_number: ['text', 20],
    postal_code: ['text', 20],
    latitude: ['decimal'],
    longitude: ['decimal'],
    timezone: ['text', 64],
    phone: ['tel', 100],
    email: ['email', 255],
    description: ['textarea', 3000],
    opening_hours: ['text', 255],
    accessibility_description: ['textarea', 3000],
    facility_ids: ['multi'],
    employees_count: ['number'],
    is_public: ['checkbox'],
    is_active: ['checkbox'],
};

export const departmentFields = {
    name: ['text', 120],
    description: ['textarea', 3000],
    parent_id: ['select', undefined, 'company.manager.field.parentDepartment'],
    manager_id: ['select'],
    location_id: ['select'],
    employees_count: ['number'],
    icon: ['text', 100],
    is_public: ['checkbox'],
    is_active: ['checkbox'],
    sort_order: ['number'],
};

export const contactFields = {
    kind: ['select'],
    value: ['text', 255],
    contact_person: ['text', 180],
    contact_position: ['text', 180],
    preferred_contact_method: ['select'],
    contact_hours: ['text', 255],
    is_public: ['checkbox'],
};

export const socialFields = {
    platform_id: ['select'],
    url: ['url', 2048],
    label: ['text', 100],
    sort_order: ['number'],
    is_public: ['checkbox'],
};

export const hiringFields = {
    name: ['text', 180],
    description: ['textarea', 3000],
    parent_id: ['select', undefined, 'company.manager.field.parentHiringStage'],
    stage_type_id: ['select'],
    interview_type: ['select'],
    estimated_duration: ['number'],
    duration_unit: ['select'],
    is_optional: ['checkbox'],
    is_public: ['checkbox'],
    sort_order: ['number'],
};

export const workplaceFields = {
    schedule_types: ['multi'],
    standard_working_hours_per_week: ['decimal'],
    working_days: ['multi'],
    working_day_start: ['time'],
    working_day_end: ['time'],
    remote_work_countries: ['multi'],
    remote_work_regions: ['multi'],
    minimum_office_days: ['number'],
    maximum_remote_days: ['number'],
    international_remote_work_available: ['checkbox'],
    overtime_available: ['checkbox'],
    four_day_workweek_available: ['checkbox'],
    flexible_working_hours: ['textarea', 2000],
    work_from_abroad_policy: ['textarea', 2000],
    home_office_policy: ['textarea', 2000],
    overtime_policy: ['textarea', 2000],
    paid_breaks_policy: ['textarea', 2000],
};

export const careerFields = {
    ...Object.fromEntries(careerFlags.map((key) => [key, ['checkbox']])),
    professional_development_budget: ['number'],
    professional_development_currency: ['select'],
    professional_development_period: ['select'],
};

export const compensationFields = {
    salary_transparency_policy: ['select'],
    salary_review_frequency: ['select'],
    salary_payment_frequency: ['select'],
    annual_bonus_available: ['checkbox'],
    performance_bonus_available: ['checkbox'],
    profit_sharing_available: ['checkbox'],
    equity_available: ['checkbox'],
    overtime_compensation_policy: ['textarea', 2000],
};

export const settingsFields = {
    default_locale: ['select'],
    default_currency: ['select'],
    default_timezone: ['text', 64],
    default_job_location: ['select'],
    default_employment_type: ['select'],
    default_contract_type: ['select'],
    default_work_mode: ['select'],
    default_salary_period: ['select'],
    default_salary_tax_type: ['select'],
    default_application_method: ['select'],
    default_recruitment_pipeline: ['select'],
    default_recruiter: ['select'],
    default_interview_duration: ['number'],
    default_job_publication_duration: ['number'],
};

export const certificationFields = {
    certification_type_id: ['select'],
    title: ['text', 180],
    issuer: ['text', 180],
    credential_number: ['text', 100],
    issued_at: ['date'],
    expires_at: ['date'],
    does_not_expire: ['checkbox'],
    credential_url: ['url', 2048],
    document_id: ['select'],
    description: ['textarea', 3000],
    is_public: ['checkbox'],
};

export const benefitFields = {
    custom_description: ['textarea', 2000],
    amount: ['number'],
    currency: ['select'],
    frequency: ['select'],
    eligibility: ['text', 1000],
    available_from: ['date'],
};

export const languageFields = {
    is_primary: ['checkbox'],
    usage_context: ['select'],
    description: ['textarea', 2000],
};

export const catalogKinds = [
    'industries', 'business_models', 'benefits', 'culture_attributes', 'workplace_facilities',
    'technologies', 'technology_specializations', 'languages', 'contract_types',
];
