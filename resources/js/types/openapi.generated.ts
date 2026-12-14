// Сгенерировано из resources/contracts/openapi.json. Команда npm run api:types.

export type AccountResponse = {
    "data": {
        "id": number;
        "name": string;
        "avatar_url"?: string;
        "email": string;
        "first_name": string | null;
        "last_name": string | null;
        "preferred_locale": string | null;
        "email_verified": boolean;
        "cabinet": string;
        "admin_level": string | null;
        "abilities": Array<string>;
    };
};

export type AdminApplicationDetail = AdminApplicationSummary & {
    "updated_at": string | null;
    "withdrawn_at": string | null;
    "status_history": Array<{
        "id": number;
        "status": string;
        "created_at": string;
    }>;
};

export type AdminApplicationDetailResponse = {
    "data": AdminApplicationDetail;
};

export type AdminApplicationSummary = {
    "id": number;
    "candidate_id": number;
    "job_id": number;
    "job": string | null;
    "company": string | null;
    "status": string;
    "has_resume": boolean;
    "created_at": string | null;
};

export type AdminDashboardResponse = {
    "data": {
        "metrics": {
            "users": number;
            "candidates": number;
            "employers": number;
            "users_active": number;
            "users_blocked": number;
            "companies": number;
            "companies_pending": number;
            "jobs_active": number;
            "jobs_closed": number;
            "jobs_expired": number;
            "jobs_archived": number;
            "jobs_draft": number;
            "jobs_paused": number;
            "applications": number;
            "submitted_resumes": number;
            "managed_resumes": number | null;
            "hires": number;
            "average_days_to_close": number | null;
            "reports_open": number;
        };
        "registrations": {
            "today": number;
            "week": number;
            "month": number;
            "year": number;
        };
        "registration_trend": Array<CountedLabel>;
        "occupations": Array<CountedLabel>;
        "skills": Array<CountedLabel>;
        "countries": Array<CountedLabel>;
        "cities": Array<CountedLabel>;
        "languages": Array<CountedLabel>;
        "technical"?: {
            "database": StorageState;
            "storage": StorageState;
            "api_requests": number;
            "error_requests": number;
        };
    };
};

export type AdminOccupationAlias = {
    "id": number;
    "name": string;
    "locale": string;
    "kind": "exact" | "alternative" | "abbreviation" | "historical" | "local";
    "active": boolean;
    "source": string;
    "revision": string;
};

export type AdminOccupationAliasInput = {
    "name": string;
    "locale": string;
    "kind": "exact" | "alternative" | "abbreviation" | "historical" | "local";
    "active": boolean;
};

export type AdminOccupationAliasPage = {
    "data": Array<AdminOccupationAlias>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type AdminOccupationAliasResponse = {
    "data": AdminOccupationAlias;
};

export type AdminOccupationAliasUpdate = {
    "name": string;
    "locale": string;
    "kind": "exact" | "alternative" | "abbreviation" | "historical" | "local";
    "active": boolean;
    "revision": string;
};

export type AdminOccupationLink = {
    "id": number;
    "kind": string;
    "name": string;
    "parent_name": string | null;
    "active": boolean;
};

export type AdminOccupationLinksInput = {
    "revision": string;
    "reference_ids": Array<number>;
};

export type AdminOccupationLinksResponse = {
    "data": {
        "revision": string;
        "entries": Array<AdminOccupationLink>;
    };
};

export type AdminOccupationMergeInput = {
    "target_id": number;
    "revision": string;
    "confirmed": boolean;
};

export type AdminOccupationMergeResponse = {
    "data": {
        "canonical_id": number | null;
        "revision": string;
        "blocked": boolean;
        "targets": Array<{
            "id": number;
            "name": string;
            "code": string;
        }>;
    };
};

export type AdminPlatformSettings = PublicPlatformSettings & {
    "revision": string;
    "registration_enabled": boolean;
    "candidate_headline_max": number;
    "candidate_headline_label": string;
    "candidate_headline_clearable": boolean;
    "candidate_field_actions": CandidateFieldActions;
    "job_field_actions": JobFieldActions;
    "candidate_headline_bounds": {
        "min": number;
        "max": number;
    };
};

export type AdminReferenceEntry = PublicReferenceEntry & {
    "labels": Record<string, unknown>;
    "description_labels": Record<string, unknown>;
    "missing_locales"?: Array<string>;
    "description_document"?: Record<string, unknown>;
    "parent_name": string | null;
    "synonyms"?: Array<string>;
    "icon_code": string | null;
    "default_icon": string | null;
};

export type AdminReferencePage = {
    "data": Array<AdminReferenceEntry>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type AdminTaxonomyContextResponse = {
    "data": {
        "merge_eligible": boolean;
        "canonical_id": number | null;
        "description_origin": string | null;
        "registry_id": number;
        "kind": string;
        "name": string;
        "code": string;
        "active": boolean;
        "translation_origins"?: Array<{
            "locale": string;
            "label_source": string | null;
            "description_source": string | null;
        }>;
        "sources": Array<{
            "source": string;
            "version": string;
            "uri": string;
            "code": string | null;
            "label_source": string | null;
            "description_source": string | null;
        }>;
        "classifications": Array<{
            "registry_id": number;
            "code": string;
            "name": string;
        }>;
    };
};

export type AdminTaxonomyImportInput = {
    "checksum": string;
    "editorial_checksum"?: string;
};

export type AdminTaxonomyNode = AdminTaxonomyPath & {
    "code": string;
    "icon": string | null;
    "active": boolean;
    "ancestors": Array<AdminTaxonomyPath>;
    "branches_count": number;
    "professions_count": number;
    "specializations_count": number;
    "children_count": number;
    "jobs_count": number;
    "missing_locales": Array<string>;
    "coverage": number;
    "missing_description_locales": Array<string>;
    "description_coverage": number;
};

export type AdminTaxonomyPage = {
    "data": Array<AdminTaxonomyNode>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type AdminTaxonomyPath = {
    "id": number;
    "registry_id": number;
    "kind": string;
    "name": string;
};

export type AdminTaxonomyQualityResponse = {
    "data": {
        "counts": {
            "categories": number;
            "subcategories": number;
            "professions": number;
            "positions": number;
            "skills": number;
            "skill_groups": number;
            "certifications": number;
            "industries": number;
            "isco_groups": number;
            "specializations": number;
            "synonyms": number;
            "relationships": number;
            "esco_occupations": number;
            "isco_mappings": number;
            "suggestions": number;
        };
        "problems": {
            "without_category": number;
            "without_skills": number;
            "empty_branches": number;
            "missing_labels": number;
            "missing_descriptions": number;
            "duplicate_codes": number;
            "invalid_parent": number;
            "missing_classification": number;
            "inactive_parent": number;
        };
        "locales": Array<string>;
        "translations": {
            "labels": number;
            "missing": number;
            "descriptions_translated": number;
            "descriptions_missing": number;
            "missing_descriptions_by_locale": Record<string, unknown>;
            "by_locale": Record<string, unknown>;
            "by_kind": Record<string, unknown>;
        };
        "dataset": TaxonomyDataset | null;
    };
};

export type AdminTaxonomyReleaseResponse = {
    "data": {
        "version": string;
        "checksum": string;
        "editorial_checksum": string;
        "installed": boolean;
        "concepts": {
            "isco": number;
            "professions": number;
            "skills": number;
            "skill_groups": number;
            "nace": number;
        };
    };
};

export type AdminUserExportInput = {
    "justification": string;
    "ids"?: Array<number>;
};

export type ApplicantProfessionalProfile = {
    "skills": Array<{
        "id": number;
        "name": string;
    }>;
    "work_history": Array<{
        "id": number;
        "position"?: string | null;
        "company"?: string | null;
        "starts_at"?: string | null;
        "ends_at"?: string | null;
        "current"?: boolean | number | null;
    }>;
};

export type ApplicantScheduledInterview = {
    "id": number;
    "status": "invited" | "accepted" | "declined" | "reschedule_requested" | "cancelled" | "completed";
    "format": "remote" | "onsite" | "phone";
    "starts_at": string;
    "ends_at": string;
};

export type ApplicationDocument = {
    "version": number | null;
    "name": string | null;
    "download_url": string;
};

export type ApplicationInterviewPreview = {
    "id": number;
    "status": string;
    "starts_at": string;
};

export type ApplicationRecipient = {
    "id": number;
    "name": string;
    "slug": string;
};

export type ApplicationSubmissionResponse = {
    "message": string;
    "application": {
        "id": number;
        "job_id": number;
        "user_id": number;
        "cover_letter": string | null;
        "answers": Array<unknown>;
        "status": string;
        "created_at": string | null;
        "resume_version_id": number | null;
        "job"?: SubmittedApplicationJob;
        "user"?: {
            "id": number;
            "name": string;
        };
    };
};

export type AvatarPerson = {
    "id": number;
    "name": string;
    "avatar_url"?: string;
};

export type BulkJobActionRequest = {
    "job_ids": Array<number>;
    "action": "pause" | "extend" | "close" | "archive";
    "expires_at"?: string | null;
};

export type BulkJobActionResponse = {
    "data": {
        "updated_count": number;
    };
};

export type CandidateActivityStats = {
    "profile_views": number;
    "resume_views": number;
    "resume_downloads": number;
    "companies_invited": number;
};

export type CandidateActivityStatsResponse = {
    "data": CandidateActivityStats;
};

export type CandidateApplication = {
    "id": number;
    "status": string;
    "job": CandidateApplicationJob | null;
    "public_status"?: "submitted" | "reviewing" | "shortlisted" | "interview" | "offer" | "hired" | "rejected" | "withdrawn" | "closed";
    "updated_at"?: string | null;
    "job_available"?: boolean;
    "cover_letter": string | null;
    "cover_letter_document"?: Record<string, unknown> | null;
    "answers": Array<unknown> | Record<string, unknown>;
    "resume": ApplicationDocument | null;
    "created_at": string | null;
    "history": Array<{
        "status": string;
        "created_at": string | null;
    }>;
    "public_timeline"?: Array<CandidateApplicationTimelineEvent>;
    "conversations": Array<{
        "id": number;
        "contact": string | null;
    }>;
    "can_withdraw": boolean;
};

export type CandidateApplicationDetail = CandidateApplication & {
    "interviews": Array<ApplicationInterviewPreview>;
};

export type CandidateApplicationDetailResponse = {
    "data": CandidateApplicationDetail;
};

export type CandidateApplicationJob = {
    "id": number;
    "title": string;
    "slug": string;
    "location": string | null;
    "company": CompanySummary | null;
};

export type CandidateApplicationPage = {
    "data": Array<CandidateApplication>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CandidateApplicationResponse = {
    "data": CandidateApplication;
};

export type CandidateApplicationTimelineEvent = {
    "status": "submitted" | "reviewing" | "shortlisted" | "interview" | "offer" | "hired" | "rejected" | "withdrawn" | "closed" | "viewed" | "offer_accepted";
    "kind": "status" | "event";
    "created_at": string | null;
};

export type CandidateCertificationDetails = {
    "certification_id"?: number | null;
    "name"?: string;
    "issuer"?: string;
    "issue_date"?: string | null;
    "expiration_date"?: string | null;
    "does_not_expire"?: boolean | null;
    "credential_id"?: string | null;
    "credential_url"?: string | null;
    "remove_document"?: boolean;
};

export type CandidateDashboardResponse = {
    "data": {
        "completion": {
            "percent": number;
            "missing": Array<string>;
        };
        "recommendations_enabled": boolean;
        "resume_guidance": Array<string>;
        "stats": CandidateActivityStats & {
            "applications": number;
            "active_applications": number;
            "in_review": number;
            "interviews": number;
            "unread_messages": number;
            "favorites": number;
            "recommendations": number;
            "saved_matches": number;
            "resumes": number;
            "open_offers": number;
            "unread_notifications": number;
        };
        "latest_applications": Array<CandidateApplication>;
        "recommendations": Array<DiscoveryJob>;
        "favorites": Array<DiscoveryJob>;
        "saved_matches": Array<DiscoveryJob>;
        "saved_searches": Array<SavedJobSearch>;
        "application_invitations": Array<{
            "id": number;
            "slug": string;
            "title": string;
            "company": string;
            "vacancy"?: DiscoveryJob;
        }>;
        "interview_invitations": Array<{
            "id": number;
            "starts_at": string;
            "job": string;
            "company": string;
        }>;
        "latest_offers": Array<CandidateOfferSummary>;
        "recent_notifications": Array<{
            "id": number;
            "title": string;
            "read_at": string | null;
            "created_at": string | null;
        }>;
    };
};

export type CandidateEducationDetails = {
    "institution_name"?: string;
    "degree"?: string | null;
    "field_of_study"?: string | null;
    "qualification"?: string | null;
    "start_date"?: string | null;
    "end_date"?: string | null;
    "currently_studying"?: boolean | null;
    "country_code"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "education_level_code"?: string | null;
    "language_code"?: string | null;
    "description"?: string | null;
    "description_document"?: Record<string, unknown> | null;
};

export type CandidateEvidenceIds = Array<number>;

export type CandidateFieldActionChanges = {
    "hide_clear"?: Array<string>;
    "enable_copy"?: Array<string>;
    "variant"?: "ghost" | "outline";
    "clear_icon"?: "close" | "lucide:circle-x";
    "copy_first"?: boolean;
    "overrides"?: Array<CandidateFieldActionOverride>;
};

export type CandidateFieldActionOverride = {
    "field": "headline" | "professional_summary" | "profession" | "specialization" | "category_key" | "subcategory_code" | "profession_code" | "specialization_id" | "additional_professions" | "qualification" | "additional_profession_codes" | "experience_level_code" | "experience_years" | "technologies" | "industries" | "industry_ids" | "achievements" | "recommendations";
    "variant"?: "ghost" | "outline";
    "clear_icon"?: "close" | "lucide:circle-x";
    "clear_tooltip"?: "action" | "field";
    "copy_first"?: true | false;
};

export type CandidateFieldActions = {
    "hide_clear": Array<string>;
    "enable_copy": Array<string>;
    "variant": "ghost" | "outline";
    "clear_icon": "close" | "lucide:circle-x";
    "copy_first": boolean;
    "overrides": Array<CandidateFieldActionOverride>;
};

export type CandidateInterviewPage = {
    "data": Array<Interview>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CandidateInterviewResponse = {
    "data": Interview;
};

export type CandidateJobSearchPage = {
    "partners"?: PartnerResults;
    "uzt"?: UztResults;
    "data": Array<CandidateJobSearchResult>;
    "filter_labels"?: Array<JobFilterLabel>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CandidateJobSearchResult = PublicJob & {
    "is_favorite": boolean;
};

export type CandidateNotification = {
    "id": number;
    "title": string;
    "message": string;
    "message_document"?: Record<string, unknown> | null;
    "category": string;
    "related_id"?: number;
    "related_slug"?: string;
    "read_at": string | null;
    "created_at": string | null;
};

export type CandidateNotificationMeta = {
    "unread": number;
    "next_cursor"?: string | null;
    "prev_cursor"?: string | null;
    "per_page"?: number;
    "current_page"?: number;
    "last_page"?: number;
    "total"?: number;
};

export type CandidateNotificationPage = {
    "data": Array<CandidateNotification>;
    "links"?: PageLinks;
    "meta": CandidateNotificationMeta;
};

export type CandidateOffer = {
    "id": number;
    "version": number;
    "title": string;
    "terms": string;
    "terms_document"?: Record<string, unknown> | null;
    "status": string;
    "expires_on": string;
    "sent_at": string | null;
    "responded_at": string | null;
};

export type CandidateOfferInboxResponse = {
    "data": Array<CandidateOfferSummary>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CandidateOfferPage = {
    "data": Array<CandidateOffer>;
    "links": PageLinks;
    "meta": CandidateOfferPageMeta;
};

export type CandidateOfferPageMeta = PageMeta & {
    "can_respond": boolean;
};

export type CandidateOfferResponse = {
    "data": CandidateOffer;
};

export type CandidateOfferSummary = {
    "id": number;
    "application_id": number;
    "title": string;
    "status": string;
    "expires_on": string;
    "sent_at": string;
    "job": string;
    "company": string;
};

export type CandidatePortfolioDetails = {
    "title"?: string;
    "description"?: string | null;
    "description_document"?: Record<string, unknown> | null;
    "project_url"?: string | null;
    "repository_url"?: string | null;
    "completed_at"?: string | null;
    "visibility"?: "private" | "employers" | "public";
    "skills"?: WorkExperienceSkillIds | null;
    "skill_ids"?: WorkExperienceSkillIds | null;
    "remove_image"?: boolean;
    "remove_asset_ids"?: Array<string>;
};

export type CandidatePreferencePoint = {
    "latitude": number;
    "longitude": number;
};

export type CandidatePrivacyChanges = {
    "profile_audience"?: "public" | "verified_employers" | "applications_only" | "private" | "employers" | "verified" | "applied";
    "hidden_company_ids"?: Array<number>;
    "show_contact_to_employers"?: boolean;
    "visible_contacts"?: Array<string>;
    "show_work_history"?: boolean;
    "recommendations_enabled"?: boolean;
    "marketing_opt_in"?: boolean;
    "field_visibility"?: CandidatePrivacyFieldChanges;
};

export type CandidatePrivacyFieldChanges = {
    "avatar"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "phone"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "email"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "resume"?: "verified_employers" | "applications_only" | "private" | "inherit";
    "work_history"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "education"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "portfolio"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "salary_expectations"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "job_search_status"?: "public" | "verified_employers" | "applications_only" | "private" | "inherit";
};

export type CandidatePrivacyFields = {
    "avatar": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "phone": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "email": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "resume": "verified_employers" | "applications_only" | "private" | "inherit";
    "work_history": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "education": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "portfolio": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "salary_expectations": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
    "job_search_status": "public" | "verified_employers" | "applications_only" | "private" | "inherit";
};

export type CandidatePrivacyResponse = {
    "data": CandidatePrivacySettings;
};

export type CandidatePrivacySettings = {
    "profile_visibility": boolean;
    "profile_audience": "public" | "verified_employers" | "applications_only" | "private" | "employers" | "verified" | "applied";
    "hidden_company_ids": Array<number>;
    "show_contact_to_employers": boolean;
    "visible_contacts": Array<string>;
    "show_work_history": boolean;
    "recommendations_enabled": boolean;
    "field_visibility": CandidatePrivacyFields;
    "marketing_opt_in": boolean;
    "marketing_consent_changed_at": string | null;
    "terms_accepted_at": string | null;
};

export type CandidatePrivateProfileResponse = {
    "data": {
        "id": number;
        "name": string;
        "email": string;
        "profile": CandidateProfileDetails;
        "job_search_status": "active_search" | "open_to_offers" | "temporarily_unavailable" | "not_interested" | null;
        "completion": {
            "percent": number;
            "missing": Array<string>;
        };
        "skills": Array<{
            "id": number;
            "name": string;
        }>;
        "field_limits": {
            "headline": number;
        };
        "professional_form": CandidateProfessionalForm;
    };
};

export type CandidateProfessionalField = {
    "key": string;
    "type": string;
    "labelKey": string;
    "maxlength"?: number;
    "min"?: number;
    "max"?: number;
    "catalog"?: string;
    "valueKey"?: string;
    "allowLegacy"?: boolean;
    "descriptionKey"?: string;
    "clearable"?: boolean;
    "copyable"?: boolean;
    "actionVariant"?: "ghost" | "outline";
    "clearIcon"?: "close" | "lucide:circle-x";
    "clearTooltip"?: "action" | "field";
    "copyFirst"?: boolean;
};

export type CandidateProfessionalForm = {
    "code": string;
    "version": number;
    "fields": Array<CandidateProfessionalField>;
};

export type CandidateProfessionalLanguageDetails = {
    "language_code"?: string | null;
    "language"?: string | null;
    "proficiency_level"?: "A1" | "A2" | "B1" | "B2" | "C1" | "C2" | "native";
    "speaking_level"?: string | null;
    "writing_level"?: string | null;
    "reading_level"?: string | null;
    "listening_level"?: string | null;
    "certified"?: boolean | null;
    "certificate_id"?: number | null;
};

export type CandidateProfessionalLinks = Array<string>;

export type CandidateProfessionalSkillDetails = {
    "skill_id"?: number;
    "proficiency_level"?: string | null;
    "years_of_experience"?: number | string | null;
    "last_used_at"?: string | null;
    "related_certifications"?: CandidateEvidenceIds | null;
    "related_portfolio_items"?: CandidateEvidenceIds | null;
    "certificate_id"?: number | null;
    "portfolio_id"?: number | null;
    "proof_url"?: string | null;
};

export type CandidateProfileDetails = CandidateProfileFields & {
    "avatar"?: string | null;
    "avatar_url"?: string | null;
    "cover_url"?: string;
    "region"?: string | null;
};

export type CandidateProfileEntry = {
    "id": number;
    "type": string;
    "details": WorkExperienceDetails | CandidateEducationDetails | CandidateCertificationDetails | CandidateProfessionalSkillDetails | CandidateProfessionalLanguageDetails | CandidatePortfolioDetails | Record<string, unknown>;
    "sort_order": number | null;
    "employment_type_label"?: string | null;
    "skills": Array<{
        "id": number;
        "name": string;
    }>;
    "catalog_labels"?: {
        "category_key"?: string;
        "subcategory_code"?: string;
        "profession_code"?: string;
        "specialization_id"?: string;
        "certification_id"?: string;
        "country_code"?: string;
        "education_level_code"?: string;
        "language_code"?: string;
        "proficiency_level"?: string;
        "speaking_level"?: string;
        "writing_level"?: string;
        "reading_level"?: string;
        "listening_level"?: string;
    };
    "evidence"?: Array<CandidateProfileEvidence>;
    "assets": Array<Record<string, unknown>>;
    "document_url": string | null;
    "created_at": string | null;
    "updated_at": string | null;
};

export type CandidateProfileEntryPage = {
    "data": Array<CandidateProfileEntry>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CandidateProfileEntryResponse = {
    "data": CandidateProfileEntry;
};

export type CandidateProfileEvidence = {
    "id": number;
    "type": "certificate" | "portfolio";
    "title": string;
};

export type CandidateProfileFields = {
    "first_name"?: string | null;
    "last_name"?: string | null;
    "headline"?: string | null;
    "professional_summary"?: string | null;
    "professional_summary_document"?: Record<string, unknown> | null;
    "email"?: string | null;
    "contact_email"?: string | null;
    "phone"?: string | null;
    "country_code"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "country"?: string | null;
    "city"?: string | null;
    "preferred_locale"?: string | null;
    "locale"?: string | null;
    "website_url"?: string | null;
    "portfolio_url"?: string | null;
    "linkedin_url"?: string | null;
    "github_url"?: string | null;
    "gitlab_url"?: string | null;
    "additional_professional_links"?: CandidateProfessionalLinks | null;
    "website"?: string | null;
    "portfolio"?: string | null;
    "linkedin"?: string | null;
    "github"?: string | null;
    "gitlab"?: string | null;
    "behance"?: string | null;
    "dribbble"?: string | null;
    "other_links"?: CandidateProfessionalLinks | null;
    "about"?: string | null;
    "about_document"?: Record<string, unknown> | null;
    "profession"?: string | null;
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "qualification"?: string | null;
    "specialization"?: string | null;
    "specialization_id"?: number | null;
    "experience_level_code"?: string | null;
    "experience_years"?: number | string | null;
    "additional_professions"?: Array<string>;
    "additional_profession_codes"?: Array<string>;
    "technologies"?: Array<string>;
    "industries"?: Array<string>;
    "industry_ids"?: Array<number>;
    "achievements"?: string | null;
    "achievements_document"?: Record<string, unknown> | null;
    "recommendations"?: string | null;
    "recommendations_document"?: Record<string, unknown> | null;
    "preferences"?: Record<string, unknown>;
};

export type CandidateResume = {
    "id": number;
    "title": string;
    "language": string;
    "visibility": "private" | "applications_only" | "discoverable";
    "is_primary": boolean;
    "is_default": boolean;
    "created_at": string | null;
    "updated_at": string | null;
    "versions": Array<CandidateResumeVersion>;
    "grants": Array<{
        "id": number;
        "company": ResumeGrantCompany | null;
        "version_id": number;
        "created_at": string | null;
    }>;
};

export type CandidateResumePage = {
    "data": Array<CandidateResume>;
    "links"?: PageLinks;
    "meta"?: PageMeta;
};

export type CandidateResumeResponse = {
    "data": CandidateResume;
};

export type CandidateResumeVersion = {
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "occupation_label"?: string | null;
    "id": number;
    "version": number;
    "name": string;
    "format": "pdf" | "docx" | "html";
    "language": string | null;
    "size_bytes": number;
    "created_at": string | null;
    "content": ResumeBuilderContent | null;
    "downloads": number;
    "views": number;
    "access_history": Array<ResumeAccessSummary>;
    "template": "classic" | "modern" | "compact" | null;
    "download_url": string;
    "preview_url": string | null;
    "pdf_url": string | null;
};

export type CandidateWorkPreferencesFields = {
    "desired_job_title"?: string | null;
    "desired_categories"?: Array<number>;
    "desired_subcategory_codes"?: Array<string>;
    "desired_profession_codes"?: Array<string>;
    "preferred_industries"?: Array<number>;
    "preferred_countries"?: Array<string>;
    "preferred_regions"?: Array<number>;
    "preferred_cities"?: Array<number>;
    "search_radius"?: number | null;
    "search_origin"?: CandidatePreferencePoint | null;
    "preferred_employment_types"?: Array<number>;
    "preferred_work_modes"?: Array<string>;
    "preferred_contract_types"?: Array<string>;
    "preferred_schedule"?: string | null;
    "expected_salary_min"?: string | number | null;
    "expected_salary_max"?: string | number | null;
    "expected_salary_currency"?: string | null;
    "expected_salary_period"?: string | null;
    "expected_salary_tax_type"?: string | null;
    "availability_date"?: string | null;
    "notice_period"?: number | null;
    "willing_to_relocate"?: boolean | null;
    "willing_to_travel"?: boolean | null;
    "remote_work_preference"?: string | null;
    "job_search_status"?: string | null;
};

export type CandidateWorkPreferencesResponse = {
    "data": CandidateWorkPreferencesFields;
    "places": {
        "countries": Record<string, unknown> | Array<unknown>;
        "regions": Record<string, unknown> | Array<unknown>;
        "cities": Record<string, unknown> | Array<unknown>;
    };
};

export type ChatApplicationContext = {
    "id": number;
    "status": string;
    "created_at": string | null;
    "history": Array<{
        "status": string;
        "created_at": string | null;
    }>;
    "interviews": Array<{
        "id": number;
        "timezone": string;
        "format": string;
        "status": string;
        "starts_at": string;
        "ends_at": string;
    }>;
};

export type ChatCandidateContext = {
    "id": number;
};

export type ChatContextCompany = {
    "id": number;
    "name": string;
    "logo": string | null;
};

export type ChatContextJob = EmployerConversationJob & {
    "is_public": boolean;
};

export type ChatHistoryMessage = {
    "id": number;
    "conversation_id": number;
    "sender_id": number;
    "content": string | null;
    "created_at": string | null;
    "updated_at": string | null;
    "read_at": string | null;
    "client_nonce"?: string | null;
    "sender": {
        "id": number;
        "name": string;
    };
    "attachments": Array<{
        "id": number;
        "name": string;
        "mime": string;
        "size_bytes": number;
        "download_url": string;
        "preview_url"?: string;
    }>;
};

export type ChatHistoryResponse = {
    "data": Array<ChatHistoryMessage>;
    "meta": {
        "older_before": number | null;
        "next_after": number | null;
        "has_more_after": boolean;
        "unread_count": number;
        "first_unread_id": number | null;
    };
    "context": {
        "blocked_by_me": boolean;
        "sending_allowed": boolean;
        "contact": {
            "id": number;
            "name": string;
            "avatar_url": string | null;
        };
        "company": ChatContextCompany | null;
        "job": ChatContextJob | null;
        "candidate": ChatCandidateContext | null;
        "application": ChatApplicationContext | null;
    };
};

export type CompanyDocument = {
    "id": number;
    "title": string;
    "type": "presentation" | "brochure" | "registration_document" | "business_license" | "tax_registration_document" | "verification_document" | "certificate" | "policy" | "recruitment_document" | "onboarding_document" | "report" | "contract_template" | "other";
    "mime": string;
    "size_bytes": number;
    "download_url": string;
};

export type CompanyDocumentChange = {
    "title": string;
    "type"?: "presentation" | "brochure" | "registration_document" | "business_license" | "tax_registration_document" | "verification_document" | "certificate" | "policy" | "recruitment_document" | "onboarding_document" | "report" | "contract_template" | "other";
    "visibility"?: "public" | "company_members" | "authorized_recruiters" | "authorized_administrators" | "private";
    "translations"?: Record<string, unknown>;
};

export type CompanyDocumentPage = {
    "data": Array<CompanyManagedDocument>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CompanyInvitation = {
    "id": number;
    "company_id": number;
    "email": string;
    "role": "company_administrator" | "director" | "analyst" | "hr_manager" | "recruiter" | "hiring_manager" | "interviewer" | "viewer";
    "status": "pending" | "accepted" | "expired" | "revoked";
    "expires_at": string;
};

export type CompanyInvitationIssued = CompanyInvitation & {
    "token": string;
};

export type CompanyInvitationIssuedResponse = {
    "data": CompanyInvitationIssued;
};

export type CompanyInvitationPreviewResponse = {
    "data": {
        "company": {
            "id": number;
            "name": string;
        };
        "role": string;
        "expires_at": string;
    };
};

export type CompanyInvitationRequest = CompanyMemberChanges & {
    "email": string;
    "role": string;
};

export type CompanyManagedDocument = CompanyDocument & {
    "visibility": string;
    "translations": Record<string, unknown>;
    "filename": string;
    "updated_at": string | null;
};

export type CompanyManagedDocumentResponse = {
    "data": CompanyManagedDocument;
};

export type CompanyMedia = CompanyMediaMetadata & {
    "id": string;
    "type": string;
    "url": string;
};

export type CompanyMediaMetadata = {
    "title"?: string | null;
    "description"?: string | null;
    "caption"?: string | null;
    "alt_text"?: string | null;
    "visibility"?: string;
    "focal_x"?: number | null;
    "focal_y"?: number | null;
    "sort_order"?: number;
    "location_id"?: number | null;
    "department_id"?: number | null;
    "translations"?: Record<string, unknown> | Array<unknown>;
};

export type CompanyMediaResponse = {
    "data": CompanyMedia;
};

export type CompanyMember = {
    "id": number;
    "company_id": number;
    "user_id": number;
    "role": "company_owner" | "company_administrator" | "director" | "analyst" | "hr_manager" | "recruiter" | "hiring_manager" | "interviewer" | "viewer";
    "position": string | null;
    "job_title": string | null;
    "department_id": number | null;
    "department_name": string | null;
    "active": boolean;
    "is_active": boolean;
    "joined_at": string;
    "permissions": Array<string>;
    "user": CompanyTeamUser;
    "jobs": Array<CompanyTeamJob>;
    "assigned_jobs": Array<CompanyTeamJob>;
    "assigned_candidates_count": number | null;
};

export type CompanyMemberChanges = {
    "role"?: "company_administrator" | "director" | "analyst" | "hr_manager" | "recruiter" | "hiring_manager" | "interviewer" | "viewer";
    "position"?: string | null;
    "job_title"?: string | null;
    "department_id"?: number | null;
    "permissions"?: Array<"jobs.view" | "jobs.manage" | "applications.view" | "applications.manage" | "candidates.search" | "company.manage" | "team.manage" | "analytics.view" | "interviews.manage" | "notes.view" | "scorecards.write" | "tasks.manage" | "talent.manage" | "stages.manage" | "offers.view" | "offers.manage" | "offers.approve">;
    "job_ids"?: Array<number>;
    "assigned_jobs"?: Array<number>;
    "active"?: boolean;
    "is_active"?: boolean;
};

export type CompanyMemberResponse = {
    "data": CompanyMember;
};

export type CompanyProfileChanges = {
    "profile_revision"?: number;
    "offices"?: Array<Record<string, unknown>>;
    "departments"?: Array<Record<string, unknown>>;
    "contacts"?: Array<Record<string, unknown>>;
    "company_social_links"?: Array<Record<string, unknown>>;
    "catalog_selections"?: Array<Record<string, unknown>>;
    "hiring_stages"?: Array<Record<string, unknown>>;
    "certifications"?: Array<Record<string, unknown>>;
    "privacy"?: Record<string, unknown> | Array<unknown> | null;
    "settings"?: Record<string, unknown> | Array<unknown> | null;
    "translations"?: Record<string, unknown> | Array<unknown> | null;
    "workplace"?: Record<string, unknown> | Array<unknown> | null;
    "career"?: Record<string, unknown> | Array<unknown> | null;
    "compensation"?: Record<string, unknown> | Array<unknown> | null;
    "name"?: string;
    "description"?: string | null;
    "description_document"?: Record<string, unknown> | null;
    "short_description"?: string | null;
    "website_url"?: string | null;
    "website"?: string | null;
    "logo"?: string | null;
    "cover_url"?: string | null;
    "legal_name"?: string | null;
    "registration_number"?: string | null;
    "vat_number"?: string | null;
    "country"?: string | null;
    "country_code"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "legal_address"?: string | null;
    "office_address"?: string | null;
    "address"?: string | null;
    "public_address"?: string | null;
    "postal_code"?: string | null;
    "office_latitude"?: number | null;
    "office_longitude"?: number | null;
    "office_hours"?: string | null;
    "arrival_instructions"?: string | null;
    "accessibility_info"?: string | null;
    "products_services"?: string | null;
    "careers_url"?: string | null;
    "phone"?: string | null;
    "email"?: string | null;
    "public_phone"?: string | null;
    "public_email"?: string | null;
    "industry_id"?: number | null;
    "industry"?: string | null;
    "size"?: string | null;
    "company_size"?: "solo" | "micro" | "small" | "medium" | "large" | "enterprise" | "global_enterprise" | "0-9" | "10-49" | "50-249" | "250-plus" | null;
    "employee_count"?: number | null;
    "employees_count"?: number | null;
    "founded_year"?: number | null;
    "linkedin_url"?: string | null;
    "facebook_url"?: string | null;
    "social_links"?: Array<string> | null;
    "additional_social_links"?: Array<string> | null;
    "office_photos"?: Array<string> | null;
    "company_languages"?: Array<string> | null;
    "history"?: string | null;
    "company_history"?: string | null;
    "culture"?: string | null;
    "company_culture"?: string | null;
    "mission"?: string | null;
    "work_conditions"?: string | null;
    "working_environment"?: string | null;
    "benefits"?: string | null;
    "development"?: string | null;
    "hiring_process"?: string | null;
    "history_document"?: Record<string, unknown> | null;
    "company_history_document"?: Record<string, unknown> | null;
    "culture_document"?: Record<string, unknown> | null;
    "company_culture_document"?: Record<string, unknown> | null;
    "mission_document"?: Record<string, unknown> | null;
    "work_conditions_document"?: Record<string, unknown> | null;
    "working_environment_document"?: Record<string, unknown> | null;
    "benefits_document"?: Record<string, unknown> | null;
    "development_document"?: Record<string, unknown> | null;
    "hiring_process_document"?: Record<string, unknown> | null;
};

export type CompanySummary = {
    "id": number;
    "name": string;
};

export type CompanyTeamDepartmentPage = {
    "data": Array<{
        "id": number;
        "name": string;
    }>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type CompanyTeamJob = {
    "id": number;
    "title": string;
};

export type CompanyTeamUser = {
    "id": number;
    "name": string;
    "email": string;
};

export type ContactMessage = {
    "id": number;
    "name": string;
    "email": string;
    "message": string;
    "category": "general" | "account" | "vacancy" | "content" | "privacy" | "accessibility" | null;
    "subject": string | null;
    "created_at": string | null;
    "resolved_at": string | null;
};

export type ContactMessagePage = {
    "data": Array<ContactMessage>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type ContactMessageRequest = {
    "name": string;
    "email": string;
    "message": string;
    "form_version"?: number;
    "category"?: "general" | "account" | "vacancy" | "content" | "privacy" | "accessibility";
    "subject"?: string;
    "privacy_accepted"?: boolean;
    "contact_website"?: string | null;
};

export type ContactMessageResponse = {
    "data": ContactMessage;
};

export type ContactReceiptResponse = {
    "data": {
        "received": boolean;
    };
};

export type CountedLabel = {
    "label": string;
    "value": number;
};

export type DictionaryTranslationDraftInput = {
    "locale": string;
    "text": string;
    "expected_revision": number;
    "comment"?: string | null;
};

export type DictionaryTranslationEntry = {
    "id": number;
    "code": string;
    "name": string;
    "parent_id": number | null;
    "parent_kind": string | null;
    "fields": {
        "name": DictionaryTranslationRow;
        "description"?: DictionaryTranslationRow;
    };
};

export type DictionaryTranslationHistoryPage = {
    "data": Array<DictionaryTranslationRevision>;
    "meta": DictionaryTranslationPageMeta;
};

export type DictionaryTranslationKind = {
    "id": "categories" | "subcategories" | "professions" | "positions" | "skills" | "skill_groups" | "isco_groups" | "industries" | "currencies" | "languages" | "language_levels" | "education_levels" | "experience_levels" | "employment_types" | "work_formats" | "contract_types" | "benefits" | "rejection_reasons" | "certifications" | "benefit_categories" | "technology_categories" | "technologies" | "technology_specializations" | "legal_forms" | "business_models" | "ownership_types" | "culture_attributes" | "workplace_facilities" | "social_platforms" | "department_templates" | "hiring_stage_templates" | "company_certification_types" | "countries" | "regions" | "cities";
    "fields": Array<"name" | "description">;
};

export type DictionaryTranslationLocale = {
    "code": string;
    "name": string;
    "is_default": boolean;
};

export type DictionaryTranslationOptionsResponse = {
    "data": {
        "kinds": Array<DictionaryTranslationKind>;
        "locales": Array<DictionaryTranslationLocale>;
    };
};

export type DictionaryTranslationPage = {
    "data": Array<DictionaryTranslationEntry>;
    "meta": DictionaryTranslationPageMeta;
};

export type DictionaryTranslationPageMeta = {
    "current_page": number;
    "last_page": number;
    "total": number;
};

export type DictionaryTranslationResponse = {
    "data": DictionaryTranslationRow;
};

export type DictionaryTranslationRevision = {
    "locale": string;
    "key": string;
    "text": string | null;
    "previous_text": string | null;
    "status": "missing" | "draft" | "machine_translated" | "needs_review" | "approved" | "published" | "outdated" | "rejected";
    "previous_status": "missing" | "draft" | "machine_translated" | "needs_review" | "approved" | "published" | "outdated" | "rejected";
    "source": "language_file" | "manual" | "imported" | "machine_translation" | "translation_memory";
    "source_hash": string;
    "revision": number;
    "comment": string | null;
    "updated_at": string | null;
    "updated_by": number | null;
    "reviewed_by": number | null;
    "published_at": string | null;
    "author"?: AvatarPerson | null;
};

export type DictionaryTranslationRow = TranslationEntry & {
    "domain": string;
    "source_locale": null;
};

export type DictionaryTranslationTransitionInput = {
    "locale": string;
    "expected_revision": number;
    "restore_revision"?: number;
    "comment"?: string | null;
};

export type DiscoveryJob = PublicJob & {
    "is_favorite": boolean;
    "matching_skills"?: number;
};

export type EmployerAddCandidateSearchListMembers = {
    "candidate_ids": Array<number>;
};

export type EmployerApplication = {
    "id": number;
    "created_at": string;
    "candidate": {
        "id": number;
        "name": string;
        "avatar_url"?: string;
    };
    "job": {
        "id": number;
        "title": string;
        "slug": string;
    };
    "stage_key": string | null;
    "stage_changed_at": string | null;
    "status": string;
    "assigned_to": number | null;
};

export type EmployerApplicationDetail = EmployerApplication & {
    "cover_letter": string | null;
    "cover_letter_document"?: Record<string, unknown> | null;
    "has_resume": boolean;
    "answers": Array<unknown> | Record<string, unknown>;
    "closing_reason": string | null;
    "closing_reason_code"?: string;
    "closing_reason_name"?: string;
    "notes": Array<{
        "id": number;
        "author_id": number | null;
        "author"?: AvatarPerson;
        "body": string;
        "body_document"?: Record<string, unknown> | null;
        "created_at": string | null;
    }>;
    "history": Array<{
        "id": number;
        "actor_id": number | null;
        "actor"?: AvatarPerson;
        "from_stage": string | null;
        "to_stage": string;
        "public_status": string | null;
        "closing_reason_code"?: string;
        "closing_reason_name"?: string;
        "created_at": string | null;
    }>;
    "can_manage": boolean;
    "can_write_notes": boolean;
    "can_score": boolean;
    "can_view_offers": boolean;
    "current_stage": RecruitmentPipelineStage;
    "stages": Array<RecruitmentPipelineStage>;
    "allowed_stage_keys": Array<string>;
    "professional_profile": ApplicantProfessionalProfile | null;
    "interviews": Array<ApplicantScheduledInterview>;
};

export type EmployerApplicationDetailResponse = {
    "data": EmployerApplicationDetail;
};

export type EmployerApplicationPage = {
    "data": Array<EmployerApplication>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type EmployerApplicationResponse = {
    "data": EmployerApplication;
};

export type EmployerCandidateDetail = EmployerSavedCandidate & {
    "is_favorite": boolean;
    "contacts": Record<string, unknown> | Array<unknown>;
    "preferences": Record<string, unknown> | Array<unknown>;
    "history": Array<Record<string, unknown>>;
    "portfolio": Array<Record<string, unknown>>;
};

export type EmployerCandidateDetailResponse = {
    "data": EmployerCandidateDetail;
};

export type EmployerCandidateInvitationJobPage = {
    "data": Array<{
        "id": number;
        "title": string;
    }>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type EmployerCandidateInvitationRequest = {
    "job_id": number;
    "company_id"?: number;
};

export type EmployerCandidateInvitationResponse = {
    "data": {
        "candidate_id": number;
        "job_id": number;
    };
};

export type EmployerCandidateSearchCard = EmployerSavedCandidate & {
    "role": string;
    "skills_count"?: number;
    "matched_skill_ids": Array<number>;
    "preferences": EmployerCandidateSearchPreferences;
    "search_actions": {
        "is_favorite": boolean;
        "can_message": boolean;
        "can_invite": boolean;
    };
};

export type EmployerCandidateSearchList = {
    "id": number;
    "name": string;
};

export type EmployerCandidateSearchListResponse = {
    "data": EmployerCandidateSearchList;
};

export type EmployerCandidateSearchPage = EmployerFavoriteCandidatesPage & {
    "data": Array<EmployerCandidateSearchCard>;
    "first_page_url": string;
    "from": number | null;
    "last_page_url": string;
    "links": Array<PageLink>;
    "next_page_url": string | null;
    "path": string;
    "prev_page_url": string | null;
    "to": number | null;
};

export type EmployerCandidateSearchPreferences = {
    "available_from"?: string | null;
    "minimum_salary"?: string | number | null;
    "desired_salary"?: string | number | null;
    "currency"?: string | null;
    "salary_period"?: string | null;
};

export type EmployerCompany = {
    "company_status"?: string;
    "profile_revision"?: number;
    "profile_completion"?: {
        "percent": number;
        "missing": Array<string>;
    };
    "offices"?: Array<Record<string, unknown>>;
    "departments"?: Array<Record<string, unknown>>;
    "contacts"?: Array<Record<string, unknown>>;
    "company_social_links"?: Array<Record<string, unknown>>;
    "catalog_selections"?: Array<Record<string, unknown>>;
    "hiring_stages"?: Array<Record<string, unknown>>;
    "certifications"?: Array<Record<string, unknown>>;
    "profile_history"?: Array<Record<string, unknown>>;
    "parent_company_options"?: Array<Record<string, unknown>>;
    "my_team_profile"?: Record<string, unknown> | null;
    "manager_options"?: Array<Record<string, unknown>>;
    "pipeline_options"?: Array<Record<string, unknown>>;
    "document_options"?: Array<Record<string, unknown>>;
    "id": number;
    "name": string;
    "slug": string;
    "description": string | null;
    "description_document": Record<string, unknown> | null;
    "website": string | null;
    "logo": string | null;
    "verified": boolean;
    "verified_at": string | null;
    "can_manage": boolean;
    "profile": EmployerCompanyProfile;
    "media": Array<CompanyMedia>;
    "verification": {
        "status": string;
        "publishing_restricted": boolean;
        "note": string | null;
    };
};

export type EmployerCompanyProfile = {
    "size_group"?: string | null;
    "privacy"?: Record<string, unknown> | Array<unknown> | null;
    "settings"?: Record<string, unknown> | Array<unknown> | null;
    "translations"?: Record<string, unknown> | Array<unknown> | null;
    "workplace"?: Record<string, unknown> | Array<unknown> | null;
    "career"?: Record<string, unknown> | Array<unknown> | null;
    "compensation"?: Record<string, unknown> | Array<unknown> | null;
    "work_modes"?: Array<string>;
    "employment_types"?: Array<string>;
    "legal_name": string | null;
    "registration_number": string | null;
    "vat_number": string | null;
    "legal_address": string | null;
    "office_address": string | null;
    "country": string | null;
    "country_code": string | null;
    "region_id": number | null;
    "city_id": number | null;
    "short_description": string | null;
    "industry": string | null;
    "industry_id": number | null;
    "size": string | null;
    "company_size": string | null;
    "employee_count": number | null;
    "founded_year": number | null;
    "email": string | null;
    "phone": string | null;
    "public_address": string | null;
    "postal_code": string | null;
    "public_email": string | null;
    "public_phone": string | null;
    "office_latitude": number | null;
    "office_longitude": number | null;
    "office_hours": string | null;
    "arrival_instructions": string | null;
    "accessibility_info": string | null;
    "products_services": string | null;
    "careers_url": string | null;
    "cover_url": string | null;
    "linkedin_url": string | null;
    "facebook_url": string | null;
    "company_languages": Array<string>;
    "social_links": Array<string>;
    "office_photos": Array<string>;
    "history": string | null;
    "mission": string | null;
    "culture": string | null;
    "work_conditions": string | null;
    "benefits": string | null;
    "development": string | null;
    "hiring_process": string | null;
    "history_document": Record<string, unknown> | null;
    "mission_document": Record<string, unknown> | null;
    "culture_document": Record<string, unknown> | null;
    "work_conditions_document": Record<string, unknown> | null;
    "benefits_document": Record<string, unknown> | null;
    "development_document": Record<string, unknown> | null;
    "hiring_process_document": Record<string, unknown> | null;
};

export type EmployerCompanyResponse = {
    "data": EmployerCompany | null;
};

export type EmployerConversationJob = {
    "id": number;
    "title": string;
    "slug": string;
};

export type EmployerCreateCandidateSearchList = {
    "name": string;
};

export type EmployerFavoriteCandidatesPage = {
    "current_page": number;
    "last_page": number;
    "per_page": number;
    "total": number;
    "data": Array<EmployerSavedCandidate>;
};

export type EmployerInterview = Interview & {
    "organizer_id": number | null;
    "interviewers": Array<{
        "id": number;
        "name": string;
    }>;
};

export type EmployerInterviewPage = {
    "data": Array<EmployerInterview>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
        "can_manage": boolean;
    };
};

export type EmployerInterviewResponse = {
    "data": EmployerInterview;
};

export type EmployerJob = PublicJob & {
    "lifecycle": string;
    "moderation_status": string;
    "published_at": string | null;
    "expires_at": string | null;
    "closed_at"?: string | null;
    "matching_requirements": Record<string, unknown> | Array<unknown>;
    "views_count": number;
    "applications_count"?: number;
    "history"?: Array<Record<string, unknown>>;
};

export type EmployerJobLabel = {
    "id": number;
    "name": string;
};

export type EmployerJobManagementPage = {
    "data": Array<EmployerJobManagementRow>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type EmployerJobManagementRow = {
    "id": number;
    "title": string;
    "lifecycle": string;
    "moderation_status": string | null;
    "published_at": string | null;
    "expires_at": string | null;
    "recruiter": EmployerJobLabel | null;
    "department": EmployerJobLabel | null;
    "priority": string;
    "salary": Record<string, unknown> | null;
    "salary_range": string | null;
    "currency": string | null;
    "location": string | null;
    "views_count": number;
    "saves_count": number;
    "applications_count": number | null;
    "interviews_count": number | null;
    "offers_count": number | null;
    "hired_count": number | null;
    "openings": number;
    "remaining": number | null;
    "actions": Array<string>;
};

export type EmployerJobResponse = {
    "data": EmployerJob;
};

export type EmployerNotification = {
    "id": string;
    "action": string;
    "subject_type": string;
    "subject_id": number;
    "actor": string | null;
    "title"?: string;
    "message"?: string;
    "message_document"?: Record<string, unknown> | null;
    "category": string;
    "related_id"?: number;
    "related_slug"?: string;
    "read_at": string | null;
    "created_at": string | null;
};

export type EmployerNotificationPage = {
    "data": Array<EmployerNotification>;
    "meta": CandidateNotificationMeta;
};

export type EmployerOffer = CandidateOffer & {
    "revision": number;
};

export type EmployerOfferResponse = {
    "data": EmployerOffer;
};

export type EmployerSavedCandidate = {
    "id": number;
    "name": string;
    "profile": Record<string, unknown> | Array<unknown>;
    "country_code"?: string;
    "email"?: string | null;
    "skills": Array<{
        "id": number;
        "name": string;
    }>;
};

export type EmployerSavedSearch = {
    "id": number;
    "filter_labels"?: Array<JobFilterLabel>;
    "name": string;
    "filters": EmployerSavedSearchFilters;
    "created_at": string;
    "skills"?: Array<{
        "id": number;
        "name": string;
    }>;
};

export type EmployerSavedSearchFilters = {
    "search"?: string | null;
    "skills"?: Array<number>;
    "profession"?: string | null;
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "specialization_id"?: number | null;
    "country"?: string | null;
    "city"?: string | null;
    "country_code"?: string | null;
    "region_id"?: number | string | null;
    "city_id"?: number | string | null;
    "qualification"?: string | null;
    "experience"?: number | string | null;
    "experience_level_code"?: string | null;
    "relocate"?: boolean | number | string | null;
    "language"?: string | null;
    "language_code"?: string | null;
    "education"?: string | null;
    "education_level_code"?: string | null;
    "certificate"?: string | null;
    "certification_id"?: number | null;
    "work_format"?: string | null;
    "work_format_code"?: string | null;
    "available_by"?: string | null;
    "salary_max"?: number | string | null;
    "currency"?: string | null;
    "search_mode"?: string | null;
    "headline"?: string | null;
    "specialization"?: string | null;
    "skill_level"?: string | null;
    "experience_max"?: number | string | null;
    "language_level"?: string | null;
    "employment_type_id"?: number | string | null;
    "updated_since"?: string | null;
    "has_resume"?: boolean | number | string | null;
    "has_portfolio"?: boolean | number | string | null;
    "salary_period"?: string | null;
};

export type EmployerSavedSearchRequest = {
    "name": string;
    "filters": EmployerSavedSearchFilters;
    "company_id"?: number;
};

export type EmployerSavedSearchResponse = {
    "data": EmployerSavedSearch;
};

export type EmployerStartCandidateConversationRequest = {
    "seeker_id": number;
    "company_id"?: number | null;
    "job_listing_id"?: number | null;
    "message": string;
    "client_nonce"?: string | null;
};

export type EmployerStartCandidateConversationResponse = {
    "conversation": {
        "id": number;
        "employer_id": number;
        "seeker_id": number;
        "company_id": number | null;
        "job_listing_id": number | null;
        "created_at": string | null;
        "updated_at": string | null;
        "employer": {
            "id": number;
            "name": string;
        };
        "seeker": {
            "id": number;
            "name": string;
        };
        "job_listing": EmployerConversationJob | null;
    };
    "message": {
        "id": number;
        "conversation_id": number;
        "sender_id": number;
        "content": string | null;
        "created_at": string | null;
        "updated_at": string | null;
        "read_at": string | null;
        "sender"?: {
            "id": number;
            "name": string;
        };
        "attachments": Array<Record<string, unknown>>;
    };
};

export type Interview = {
    "id": number;
    "application_id": number;
    "title": string | null;
    "interview_type": "online" | "phone" | "onsite";
    "format": "remote" | "onsite" | "phone";
    "status": "invited" | "accepted" | "declined" | "reschedule_requested" | "cancelled" | "completed";
    "starts_at": string;
    "ends_at": string;
    "proposed_at": string | null;
    "timezone": string;
    "location": string | null;
    "meeting_url": string | null;
    "contact": string | null;
    "description": string | null;
    "candidate_message": string | null;
    "instructions": string | null;
    "instructions_document"?: Record<string, unknown>;
    "job": InterviewJob | null;
    "company": InterviewCompany | null;
};

export type InterviewCalendarResponse = {
    "data": Array<{
        "date": string;
        "count": number;
    }>;
};

export type InterviewCompany = {
    "id": number;
    "name": string;
};

export type InterviewHistoryPage = {
    "data": Array<{
        "id": number;
        "action": string;
        "created_at": string | null;
        "actor": string | null;
        "status": string | null;
        "timezone": string | null;
        "starts_at": string | null;
        "ends_at": string | null;
        "previous_starts_at": string | null;
        "previous_ends_at": string | null;
        "proposed_at": string | null;
    }>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type InterviewJob = {
    "id": number;
    "title": string;
};

export type InterviewResponseInput = {
    "status": "accepted" | "declined" | "reschedule_requested";
    "proposed_at"?: string | null;
};

export type InterviewScheduleInput = {
    "interview_type"?: "online" | "phone" | "onsite";
    "format"?: "remote" | "onsite" | "phone";
    "title"?: string | null;
    "starts_at"?: string;
    "ends_at"?: string;
    "timezone"?: string | null;
    "location"?: string | null;
    "meeting_url"?: string | null;
    "organizer_id"?: number | null;
    "interviewers"?: Array<number>;
    "contact"?: string | null;
    "description"?: string | null;
    "candidate_message"?: string | null;
    "instructions"?: string | null;
    "instructions_document"?: Record<string, unknown> | null;
};

export type JobCardApplication = {
    "id": number;
    "status": string;
};

export type JobCardExperience = {
    "code": string;
    "label": string;
};

export type JobCardFacts = {
    "work_format": string | null;
    "experience": JobCardExperience | null;
    "salary": JobCardSalary | null;
    "salary_negotiable"?: boolean;
    "summary": string | null;
    "is_new": boolean;
    "application_deadline_passed"?: boolean;
    "external_application"?: boolean;
    "primary_skills": Array<{
        "id": number;
        "name": string;
    }>;
};

export type JobCardSalary = {
    "min": string | null;
    "max": string | null;
    "currency": string;
    "period": string | null;
    "basis": string | null;
};

export type JobCardState = {
    "id": number;
    "is_favorite": boolean;
    "application": JobCardApplication | null;
};

export type JobCardStatesResponse = {
    "data": Array<JobCardState>;
};

export type JobDetailSectionLayout = {
    "revision": number;
    "sections": Array<JobDetailSectionSetting>;
};

export type JobDetailSectionSetting = {
    "key": string;
    "visible": boolean;
};

export type JobDetailSectionsResponse = {
    "data": JobDetailSectionLayout;
};

export type JobDiscoveryNode = {
    "id": number;
    "kind": "categories" | "subcategories" | "professions" | "countries" | "regions" | "cities";
    "name": string;
    "description": string | null;
    "icon": string | null;
    "jobs_count": number | null;
    "image"?: PublicMediaImage;
    "country_code"?: string;
    "region_id"?: number | null;
};

export type JobDiscoveryResponse = {
    "data": {
        "kind": "categories" | "subcategories" | "professions" | "countries" | "regions" | "cities";
        "root": "categories" | "countries";
        "hierarchy": Array<JobDiscoveryNode>;
        "filters": {
            "category_id"?: number;
            "subcategory_id"?: number;
            "profession_id"?: number;
            "country_code"?: string;
            "region_id"?: number;
            "city_id"?: number;
        };
        "children_kind": "categories" | "subcategories" | "professions" | "countries" | "regions" | "cities" | null;
        "children": Array<JobDiscoveryNode>;
        "page": number;
        "last_page": number;
        "partners"?: PartnerResults;
        "uzt"?: UztResults;
        "jobs_count": number | null;
        "latest_jobs": Array<PublicHomeJob>;
        "cities": Array<JobDiscoveryNode>;
        "popular_professions": Array<{
            "id": number;
            "name": string;
            "jobs_count": number;
        }>;
        "categories": Array<JobDiscoveryNode>;
        "companies": Array<{
            "id": number;
            "name": string;
            "slug": string;
            "logo": string | null;
            "verified": boolean;
            "jobs_count": number;
        }>;
        "skills": Array<{
            "id": number;
            "name": string;
        }>;
    };
};

export type JobEditorAdditionalCategories = Array<number>;

export type JobEditorCertifications = Array<number>;

export type JobEditorChoice = {
    "id": number;
    "name": string;
};

export type JobEditorConditions = {
    "weekly_hours"?: number | string | null;
    "schedule"?: string | null;
    "schedule_type"?: string | null;
    "contract_type"?: string | null;
    "starts_on"?: string | null;
    "application_deadline"?: string | null;
    "probation_months"?: number | string | null;
    "probation_period"?: number | string | null;
    "probation_period_unit"?: string | null;
    "business_travel_required"?: boolean | number | string | null;
    "travel_percent"?: number | string | null;
};

export type JobEditorDraftResponse = {
    "data": {
        "id": number | null;
        "job_id": number | null;
        "company_id": number;
        "copied_from_id"?: number | null;
        "revision": number | null;
        "status": string;
        "job_status"?: string;
        "form": JobEditorForm | Array<unknown>;
        "updated_at"?: string | null;
        "skills": Array<JobEditorChoice>;
        "reused"?: boolean;
        "published_job"?: JobEditorPublishedJob | null;
    };
};

export type JobEditorForm = {
    "title"?: string | null;
    "category_id"?: number | null;
    "subcategory_id"?: number | null;
    "job_type_id"?: number | null;
    "profession_id"?: number | null;
    "specialization_id"?: number | null;
    "additional_category_ids"?: JobEditorAdditionalCategories | null;
    "required_certification_ids"?: JobEditorCertifications | null;
    "preferred_certification_ids"?: JobEditorCertifications | null;
    "language"?: string | null;
    "work_format"?: string | null;
    "career_level"?: string | null;
    "department_id"?: number | null;
    "recruiter_id"?: number | null;
    "company_office_id"?: number | null;
    "priority"?: string | null;
    "openings"?: number | null;
    "summary"?: string | null;
    "description"?: Record<string, unknown> | null;
    "responsibilities"?: Array<unknown> | null;
    "requirements"?: Array<unknown> | null;
    "preferred_qualifications"?: Array<unknown> | null;
    "benefits"?: Array<unknown> | null;
    "benefit_codes"?: Array<unknown> | null;
    "hiring_process"?: string | null;
    "hiring_process_document"?: Record<string, unknown> | null;
    "education_level"?: string | null;
    "salary"?: Record<string, unknown> | Array<unknown> | null;
    "location"?: JobEditorLocation | Array<unknown> | null;
    "additional_locations"?: JobEditorWorkplaces | null;
    "required_skill_ids"?: Array<unknown> | null;
    "preferred_skill_ids"?: Array<unknown> | null;
    "languages"?: Array<unknown> | null;
    "experience_min"?: number | string | null;
    "experience_max"?: number | string | null;
    "certificates"?: Array<unknown> | null;
    "conditions"?: JobEditorConditions | Array<unknown> | null;
    "application"?: Record<string, unknown> | Array<unknown> | null;
    "contact"?: Record<string, unknown> | Array<unknown> | null;
    "screening_questions"?: Array<unknown> | null;
    "expires_on"?: string | null;
};

export type JobEditorFormInput = JobEditorForm & {
    "work_mode"?: "office" | "hybrid" | "remote";
    "category_key"?: string;
    "subcategory_code"?: string;
    "profession_code"?: string;
};

export type JobEditorLocation = PublicJobLocation & {
    "latitude"?: number | string | null;
    "longitude"?: number | string | null;
};

export type JobEditorPublishedJob = {
    "id": number;
    "slug": string;
    "status": string;
};

export type JobEditorWorkplace = {
    "country"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "city_name"?: string | null;
};

export type JobEditorWorkplaces = Array<JobEditorWorkplace>;

export type JobFieldActionChanges = {
    "hide_clear"?: Array<"title" | "category_id" | "subcategory_id" | "job_type_id" | "language" | "work_format" | "career_level" | "openings" | "priority" | "department_id" | "recruiter_id" | "location.address" | "location.postal_code" | "salary.min" | "salary.max" | "salary.currency" | "salary.period" | "salary.basis" | "conditions.weekly_hours" | "conditions.schedule" | "conditions.starts_on" | "expires_on">;
    "enable_copy"?: Array<"title" | "location.address" | "conditions.schedule">;
    "enable_reset"?: Array<"openings">;
    "variant"?: "ghost" | "outline";
    "clear_icon"?: "close" | "lucide:circle-x";
    "copy_first"?: boolean;
    "overrides"?: Array<JobFieldActionOverride>;
};

export type JobFieldActionOverride = {
    "field": "title" | "category_id" | "subcategory_id" | "job_type_id" | "language" | "work_format" | "career_level" | "openings" | "priority" | "department_id" | "recruiter_id" | "location.address" | "location.postal_code" | "salary.min" | "salary.max" | "salary.currency" | "salary.period" | "salary.basis" | "conditions.weekly_hours" | "conditions.schedule" | "conditions.starts_on" | "expires_on";
    "variant"?: "ghost" | "outline";
    "clear_icon"?: "close" | "lucide:circle-x";
    "clear_tooltip"?: "action" | "field";
    "copy_first"?: true | false;
};

export type JobFieldActions = {
    "hide_clear": Array<"title" | "category_id" | "subcategory_id" | "job_type_id" | "language" | "work_format" | "career_level" | "openings" | "priority" | "department_id" | "recruiter_id" | "location.address" | "location.postal_code" | "salary.min" | "salary.max" | "salary.currency" | "salary.period" | "salary.basis" | "conditions.weekly_hours" | "conditions.schedule" | "conditions.starts_on" | "expires_on">;
    "enable_copy": Array<"title" | "location.address" | "conditions.schedule">;
    "enable_reset": Array<"openings">;
    "variant": "ghost" | "outline";
    "clear_icon": "close" | "lucide:circle-x";
    "copy_first": boolean;
    "overrides": Array<JobFieldActionOverride>;
};

export type JobFilterLabel = {
    "field": string;
    "value": string;
    "label": string;
};

export type JobOccupationLabel = {
    "id": number;
    "code": string;
    "name": string;
};

export type JobRecruitmentChanges = {
    "assigned_to"?: number | null;
    "priority"?: "low" | "normal" | "high" | "urgent";
    "openings"?: number;
};

export type JobRecruitmentResponse = {
    "data": {
        "assigned_to": number | null;
        "priority": string;
        "openings": number;
        "hired": number | null;
        "remaining": number | null;
        "saves": number;
        "interviews": number | null;
        "offers": number | null;
        "can_manage": boolean;
    };
};

export type LinkResumeAlertRequest = {
    "company_id": number;
};

export type MachineTranslationError = {
    "key": string;
    "code": string;
};

export type MachineTranslationPreviewInput = {
    "locale": string;
    "provider": "memory" | "deepl";
    "selection": "missing" | "outdated" | "selected";
    "domain"?: "frontend" | "backend" | "shared" | "enums" | "validation" | "emails" | "notifications" | "documents" | "seo" | "vendor" | null;
    "group"?: string | null;
    "keys"?: Array<string>;
};

export type MachineTranslationProvider = {
    "id": "memory" | "deepl";
    "label_key": string;
    "configured": boolean;
    "external": boolean;
    "requires_review": boolean;
    "max_batch": number;
    "max_characters": number;
};

export type MachineTranslationProvidersResponse = {
    "data": Array<MachineTranslationProvider>;
};

export type MachineTranslationTask = {
    "id": number;
    "locale": string;
    "provider": "memory" | "deepl";
    "selection": "missing" | "outdated" | "selected";
    "status": "preview" | "ready" | "processing" | "paused" | "completed" | "failed";
    "total": number;
    "completed": number;
    "skipped": number;
    "failed": number;
    "remaining": number;
    "truncated": boolean;
    "estimated_characters": number;
    "characters": number;
    "uncertain_characters": number;
    "external": boolean;
    "estimated_cost": null;
    "errors": Array<MachineTranslationError>;
    "can_confirm": boolean;
    "can_process": boolean;
    "can_pause": boolean;
    "can_resume": boolean;
    "can_retry": boolean;
    "created_at": string;
    "updated_at": string;
};

export type MachineTranslationTaskPage = {
    "data": Array<MachineTranslationTask>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type MachineTranslationTaskResponse = {
    "data": MachineTranslationTask;
};

export type NotificationPreferencesChanges = {
    "search_digest"?: "off" | "daily" | "weekly";
    "in_app"?: {
        "applications"?: boolean;
        "jobs"?: boolean;
        "messages"?: boolean;
        "interviews"?: boolean;
        "recommendations"?: boolean;
        "saved_searches"?: boolean;
        "security"?: boolean;
        "system"?: boolean;
    };
    "email"?: {
        "applications"?: boolean;
    };
};

export type NotificationPreferencesResponse = {
    "data": {
        "search_digest": "off" | "daily" | "weekly";
        "in_app": {
            "applications": boolean;
            "jobs": boolean;
            "messages": boolean;
            "interviews": boolean;
            "recommendations": boolean;
            "saved_searches": boolean;
            "security": boolean;
            "system": boolean;
        };
        "email": {
            "applications"?: boolean;
        };
    };
};

export type OccupationPath = {
    "category_id": number;
    "category_key": string;
    "category_name": string;
    "subcategory_id": number | null;
    "subcategory_code": string | null;
    "subcategory_name": string | null;
};

export type OccupationPathPage = {
    "data": Array<OccupationPath>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type OccupationRecommendationsResponse = {
    "data": {
        "essential_skills": Array<JobEditorChoice>;
        "optional_skills": Array<JobEditorChoice>;
        "certifications": Array<JobEditorChoice>;
        "qualification_review": boolean;
    };
};

export type OnboardingResponse = {
    "data": {
        "company_id": number | null;
        "version": number;
        "current_step": "identity" | "profession" | "skills" | "location" | "preferences" | "salary" | "resume" | "privacy" | "company" | "legal" | "office" | "industry" | "size" | "logo" | "description" | "team" | "verification" | "vacancy" | null;
        "finished_at": string | null;
        "can_finish": boolean;
        "steps": Array<{
            "id": "identity" | "profession" | "skills" | "location" | "preferences" | "salary" | "resume" | "privacy" | "company" | "legal" | "office" | "industry" | "size" | "logo" | "description" | "team" | "verification" | "vacancy";
            "status": "pending" | "done" | "skipped" | "submitted" | "unavailable";
            "required": boolean;
        }>;
    };
};

export type OnboardingUpdate = {
    "operation": "visit" | "skip" | "review" | "finish";
    "step"?: "identity" | "profession" | "skills" | "location" | "preferences" | "salary" | "resume" | "privacy" | "company" | "legal" | "office" | "industry" | "size" | "logo" | "description" | "team" | "verification" | "vacancy";
    "version": number;
};

export type PageLink = {
    "url": string | null;
    "label": string;
    "active": boolean;
    "page"?: number | null;
};

export type PageLinks = {
    "first": string;
    "last": string;
    "prev": string | null;
    "next": string | null;
};

export type PageMeta = {
    "current_page": number;
    "from": number | null;
    "last_page": number;
    "links": Array<PageLink>;
    "path": string;
    "per_page": number;
    "to": number | null;
    "total": number;
};

export type PartnerResults = {
    "total": number;
    "last_page": number;
    "data": Array<PartnerVacancy>;
};

export type PartnerVacancy = {
    "number": string;
    "filter_labels"?: Array<string>;
    "country_id"?: number | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "category_id"?: number | null;
    "subcategory_id"?: number | null;
    "profession_id"?: number | null;
    "country": string;
    "title": string;
    "employer": string | null;
    "location": string | null;
    "category": string | null;
    "pay_min": string | null;
    "pay_max": string | null;
    "expires_on": string;
    "url": string;
    "source_url": string;
};

export type PlatformContentDraftInput = {
    "title": string;
    "body"?: string | null;
    "body_document"?: Record<string, unknown> | null;
    "expected_revision": number;
};

export type PlatformContentRevision = {
    "slug": string;
    "locale": string;
    "title": string;
    "body": string;
    "body_document": Record<string, unknown> | null;
    "version": number;
    "status": "missing" | "draft" | "machine_translated" | "needs_review" | "approved" | "published" | "outdated" | "rejected";
    "actor_id": number | null;
    "created_at": string;
    "published_at": string | null;
};

export type PlatformContentRevisionPage = {
    "data": Array<PlatformContentRevision>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type PlatformContentRevisionResponse = {
    "data": PlatformContentRevision;
};

export type PlatformContentTransitionInput = {
    "expected_revision": number;
    "restore_revision"?: number;
};

export type PlatformQualityDataset = {
    "code": string;
    "version": string | null;
    "expected": number;
    "present": number;
    "missing_count": number;
    "missing_keys": Array<string>;
};

export type PlatformQualityReport = {
    "checked_at": string;
    "revision": string;
    "environment": string;
    "worktree_dirty"?: boolean;
    "gates": Array<{
        "code": string;
        "status": string;
    }>;
};

export type PlatformQualityResponse = {
    "data": {
        "observed_at": string;
        "datasets": Array<PlatformQualityDataset>;
        "latest_report": PlatformQualityReport | null;
    };
};

export type PlatformSettingsChanges = {
    "revision"?: string;
    "registration_enabled"?: boolean;
    "maintenance_banner"?: string | null;
    "candidate_headline_max"?: number;
    "candidate_headline_label"?: string;
    "candidate_headline_clearable"?: boolean;
    "public_header_order"?: Array<"home" | "jobs" | "locations" | "companies" | "about" | "contact">;
    "public_header_icons"?: PublicHeaderIcons;
    "public_header_hidden"?: Array<string>;
    "candidate_field_actions"?: CandidateFieldActionChanges;
    "job_field_actions"?: JobFieldActionChanges;
    "ui_density"?: "compact" | "comfortable";
    "ui_card_radius"?: "standard" | "soft";
    "ui_motion"?: "standard" | "fast";
    "ui_sidebar_default"?: "expanded" | "collapsed";
    "ui_brand_icon"?: string;
    "ui_navigation_search"?: boolean;
    "ui_home_categories"?: boolean;
    "ui_home_companies"?: boolean;
    "ui_job_preview"?: boolean;
    "ui_search_salary"?: boolean;
    "ui_company_navigation"?: boolean;
};

export type PlatformSettingsResponse = {
    "data": AdminPlatformSettings;
};

export type PlatformThemeDraftRequest = {
    "revision": number;
    "tokens": PlatformThemeTokens;
    "typography"?: PlatformThemeDraftTypography;
};

export type PlatformThemeDraftTypography = {
    "page_heading": number;
    "section_heading": number;
    "card_heading"?: number;
    "body_text"?: number;
};

export type PlatformThemePublication = {
    "id": number;
    "published_at": string;
    "restored_from_id": number | null;
    "typography": PlatformThemeTypography;
};

export type PlatformThemePublishRequest = {
    "revision": number;
};

export type PlatformThemeResponse = {
    "data": {
        "revision": number;
        "tokens": PlatformThemeTokens;
        "typography": PlatformThemeTypography;
        "publication": PlatformThemePublication | null;
        "history": Array<PlatformThemePublication>;
        "history_page": number;
        "history_has_next": boolean;
    };
};

export type PlatformThemeRestoreRequest = {
    "revision": number;
    "publication_id": number;
};

export type PlatformThemeTokens = {
    "primary": string;
    "primary-hover": string;
    "primary-active": string;
    "on-primary": string;
    "canvas": string;
    "surface": string;
    "surface-muted": string;
    "text": string;
    "text-secondary": string;
    "text-muted": string;
    "input-border": string;
};

export type PlatformThemeTypography = {
    "page_heading": number;
    "section_heading": number;
    "card_heading": number;
    "body_text": number;
};

export type PlatformUiPreferences = {
    "ui_density": "compact" | "comfortable";
    "ui_card_radius": "standard" | "soft";
    "ui_motion": "standard" | "fast";
    "ui_sidebar_default": "expanded" | "collapsed";
    "ui_brand_icon": string;
    "ui_navigation_search": boolean;
    "ui_home_categories": boolean;
    "ui_home_companies": boolean;
    "ui_job_preview": boolean;
    "ui_search_salary": boolean;
    "ui_company_navigation": boolean;
};

export type ProfessionReviewInput = {
    "status": string;
    "profession_id"?: number | null;
    "review_note"?: string | null;
};

export type ProfessionSuggestion = {
    "id": number;
    "company_id": number;
    "category_id": number;
    "subcategory_id": number;
    "profession_name": string;
    "description": string;
    "alternative_names": Array<string>;
    "suggested_skills": Array<string>;
    "locale": string;
    "justification": string;
    "status": string;
    "profession_id": number | null;
    "review_note": string | null;
    "created_at": string;
    "reviewed_at": string | null;
    "category_label": string | null;
    "subcategory_label": string | null;
    "possible_duplicates": Array<{
        "id": number;
        "code": string;
        "name": string;
    }>;
};

export type ProfessionSuggestionInput = {
    "profession_name": string;
    "category_id": number;
    "subcategory_id": number;
    "description": string;
    "alternative_names"?: Array<string>;
    "suggested_skills"?: Array<string>;
    "locale": string;
    "justification": string;
};

export type ProfessionSuggestionPage = {
    "data": Array<ProfessionSuggestion>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type ProfessionSuggestionResponse = {
    "data": ProfessionSuggestion;
};

export type PublicCompanyBranding = {
    "tagline": string | null;
    "city": string | null;
    "size_group": string | null;
    "company_type": string | null;
    "work_modes": Array<string>;
    "benefits": Array<string>;
    "technologies": Array<string>;
};

export type PublicCompanyDirectoryEntry = {
    "id": number;
    "name": string;
    "slug": string;
    "description": string | null;
    "website": string | null;
    "logo": string | null;
    "verified": boolean;
    "jobs_count": number;
    "directory"?: PublicCompanyDirectoryFacts | null;
    "branding"?: PublicCompanyBranding | null;
};

export type PublicCompanyDirectoryFacts = {
    "short_description": string | null;
    "industry": string | null;
    "size": string | null;
    "country_code": string | null;
    "country": string | null;
};

export type PublicCompanyDirectoryResponse = {
    "data": Array<PublicCompanyDirectoryEntry>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type PublicCompanyProfile = {
    "gallery"?: Array<Record<string, unknown>>;
    "tagline"?: string | null;
    "short_name"?: string | null;
    "company_type"?: string | null;
    "ownership_type"?: string | null;
    "size_group"?: string | null;
    "vision"?: string | null;
    "values"?: string | null;
    "team_description"?: string | null;
    "management_style_description"?: string | null;
    "employee_development_description"?: string | null;
    "work_life_balance_description"?: string | null;
    "inclusion_description"?: string | null;
    "communication_description"?: string | null;
    "career_development_description"?: string | null;
    "compensation_description"?: string | null;
    "short_description": string | null;
    "industry": string | null;
    "industry_id": number | null;
    "size": string | null;
    "company_size": "solo" | "micro" | "small" | "medium" | "large" | "enterprise" | "global_enterprise" | "0-9" | "10-49" | "50-249" | "250-plus" | null;
    "employee_count": number | null;
    "founded_year": number | null;
    "country_code": string | null;
    "public_address": string | null;
    "postal_code": string | null;
    "location": {
        "country": string | null;
        "region": string | null;
        "city": string | null;
    };
    "office_latitude": number | null;
    "office_longitude": number | null;
    "office_hours": string | null;
    "arrival_instructions": string | null;
    "accessibility_info": string | null;
    "products_services": string | null;
    "careers_url": string | null;
    "public_email": string | null;
    "public_phone": string | null;
    "linkedin_url": string | null;
    "facebook_url": string | null;
    "company_languages": Array<string>;
    "social_links": Array<string>;
    "office_photos": Array<string>;
    "cover_url": string | null;
    "history": string | null;
    "company_history": string | null;
    "mission": string | null;
    "culture": string | null;
    "work_conditions": string | null;
    "benefits": string | null;
    "development": string | null;
    "hiring_process": string | null;
    "history_document"?: Record<string, unknown>;
    "mission_document"?: Record<string, unknown>;
    "culture_document"?: Record<string, unknown>;
    "work_conditions_document"?: Record<string, unknown>;
    "benefits_document"?: Record<string, unknown>;
    "development_document"?: Record<string, unknown>;
    "hiring_process_document"?: Record<string, unknown>;
};

export type PublicCompanyResponse = {
    "data": {
        "id": number;
        "name": string;
        "slug": string;
        "description": string | null;
        "description_document"?: Record<string, unknown> | null;
        "website": string | null;
        "logo": string | null;
        "verified": boolean;
        "job_directions"?: Array<{
            "id": number;
            "code": string | null;
            "name": string;
            "jobs_count": number;
        }>;
        "profile": PublicCompanyProfile | null;
        "sections"?: PublicCompanySections;
        "jobs_count": number;
        "jobs": Array<Record<string, unknown>>;
    };
    "meta": {
        "jobs": {
            "current_page": number;
            "last_page": number;
            "per_page": number;
            "total": number;
        };
    };
};

export type PublicCompanySectionLocation = {
    "id": number;
    "name": string;
    "location_type": string;
    "country_code"?: string | null;
    "country": string | null;
    "region": string | null;
    "city": string | null;
    "address": string | null;
    "latitude": number | null;
    "longitude": number | null;
    "description": string | null;
    "opening_hours": string | null;
    "accessibility_description": string | null;
    "facilities": Array<{
        "id": number;
        "label": string;
        "icon": string | null;
    }>;
    "phone"?: string | null;
    "email"?: string | null;
    "is_headquarters": boolean;
};

export type PublicCompanySections = {
    "locations"?: Array<PublicCompanySectionLocation>;
    "contacts"?: Array<Record<string, unknown>>;
    "social_links"?: Array<Record<string, unknown>>;
    "catalog"?: Record<string, unknown>;
    "hiring_stages"?: Array<Record<string, unknown>>;
    "departments"?: Array<Record<string, unknown>>;
    "documents"?: Array<CompanyDocument>;
    "team"?: Array<Record<string, unknown>>;
    "certifications"?: Array<Record<string, unknown>>;
    "working_languages"?: Array<PublicCompanyWorkingLanguage>;
    "work_modes"?: Array<string>;
    "employment_types"?: Array<string>;
    "workplace"?: Record<string, unknown> | Array<unknown> | null;
    "career"?: Record<string, unknown> | Array<unknown> | null;
    "compensation"?: Record<string, unknown> | Array<unknown> | null;
};

export type PublicCompanyWorkingLanguage = {
    "code": string;
    "label": string;
    "is_primary": boolean;
    "usage_context": string | null;
    "description": string | null;
};

export type PublicHeaderIcons = {
    "home": string;
    "jobs": string;
    "companies": string;
    "locations": string;
    "about": string;
    "contact": string;
};

export type PublicHomeJob = {
    "category"?: string | null;
    "category_id"?: number | null;
    "subcategory"?: JobOccupationLabel;
    "profession"?: JobOccupationLabel;
    "specialization"?: JobOccupationLabel;
    "id": number;
    "title": string;
    "slug": string;
    "description": string;
    "location": string | null;
    "country"?: string | null;
    "city"?: string | null;
    "currency"?: string | null;
    "salary_range": string | null;
    "card"?: JobCardFacts;
    "posted_at": string | null;
    "type": string | null;
    "company": {
        "name": string;
        "logo": string | null;
        "verified"?: boolean;
    };
};

export type PublicHomeResponse = {
    "data": {
        "quick_counts": {
            "today": number;
            "week": number;
            "salary": number;
            "remote": number;
        };
        "popular_professions": Array<{
            "id": number;
            "name": string;
            "jobs_count": number;
        }>;
        "partners"?: PartnerResults;
        "uzt"?: UztResults;
        "total_jobs": number;
        "total_hiring_companies": number;
        "latest_jobs": Array<PublicHomeJob>;
        "categories": Array<{
            "id": number;
            "name": string;
            "icon": string | null;
            "jobs_count": number;
        }>;
        "companies": Array<{
            "id": number;
            "name": string;
            "slug": string;
            "logo": string | null;
            "description": string | null;
            "website": string | null;
            "verified": boolean;
            "jobs_count": number;
        }>;
        "cities": Array<{
            "name": string;
            "country": string;
            "city_id"?: number;
            "region_id"?: number | null;
            "jobs_count": number;
        }>;
    };
};

export type PublicJob = {
    "subcategory"?: JobOccupationLabel;
    "profession"?: JobOccupationLabel;
    "id": number;
    "title": string;
    "slug": string;
    "description": string;
    "country": string | null;
    "city": string | null;
    "currency": string | null;
    "location": string | null;
    "salary_range": string | null;
    "card"?: JobCardFacts;
    "screening_questions": Array<PublicScreeningQuestion | string>;
    "screening_key": string | null;
    "form"?: PublicJobForm;
    "is_public"?: boolean;
    "accepts_applications"?: boolean;
    "status": "active" | "closed";
    "created_at": string | null;
    "posted_at": string | null;
    "company": {
        "id": number;
        "name": string;
        "slug": string;
        "logo": string | null;
        "verified"?: boolean;
        "website": string | null;
        "description": string | null;
        "description_document"?: Record<string, unknown> | null;
    };
    "category": string | null;
    "category_id": number | null;
    "type": string | null;
    "job_type_id": number | null;
    "taxonomy"?: Array<JobDiscoveryNode>;
    "cover_image"?: PublicMediaImage | null;
    "skills": Array<{
        "id": number;
        "name": string;
    }>;
};

export type PublicJobDetailSectionsResponse = {
    "data": {
        "sections": Array<string>;
    };
};

export type PublicJobForm = {
    "subcategory_id"?: number | null;
    "profession_id"?: number | null;
    "specialization_id"?: number | null;
    "certifications"?: Array<JobEditorChoice>;
    "additional_category_ids"?: Array<number>;
    "required_certification_ids"?: Array<number>;
    "preferred_certification_ids"?: Array<number>;
    "language"?: string | null;
    "work_format"?: string | null;
    "career_level"?: string | null;
    "summary"?: string | null;
    "description"?: Record<string, unknown> | Array<unknown> | null;
    "responsibilities"?: Array<unknown>;
    "requirements"?: Array<unknown>;
    "preferred_qualifications"?: Array<unknown>;
    "benefits"?: Array<unknown>;
    "benefit_codes"?: Array<string>;
    "hiring_process"?: string | null;
    "hiring_process_document"?: Record<string, unknown> | null;
    "education_level"?: number | string | null;
    "required_skill_ids"?: Array<unknown>;
    "preferred_skill_ids"?: Array<unknown>;
    "languages"?: Array<unknown>;
    "experience_min"?: number | null;
    "experience_max"?: number | null;
    "certificates"?: Array<unknown>;
    "salary": Record<string, unknown> | Array<unknown> | null;
    "conditions": Record<string, unknown> | Array<unknown>;
    "application": Record<string, unknown> | Array<unknown>;
    "contact": Record<string, unknown> | Array<unknown> | null;
    "location": PublicJobLocation | Array<unknown>;
    "additional_locations"?: Array<PublicJobWorkplace>;
};

export type PublicJobLocation = {
    "country"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "city_name"?: string | null;
    "address"?: string | null;
    "postal_code"?: string | null;
    "remote_countries"?: Array<string>;
    "relocation"?: boolean;
    "visa_sponsorship"?: boolean;
};

export type PublicJobPage = {
    "partners"?: PartnerResults;
    "uzt"?: UztResults;
    "data": Array<PublicJob>;
    "filter_labels"?: Array<JobFilterLabel>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type PublicJobWorkplace = {
    "country": string;
    "region_id"?: number | null;
    "city_id": number;
    "city_name": string;
};

export type PublicMediaImage = {
    "url": string;
    "width": number;
    "height": number;
    "alt": string;
    "synthetic": boolean;
    "credit"?: {
        "name": string;
        "source_url": string;
        "license": string;
        "license_url": string;
    };
};

export type PublicPlatformSettings = PlatformUiPreferences & {
    "maintenance_banner": string | null;
    "public_header_order": Array<"home" | "jobs" | "locations" | "companies" | "about" | "contact">;
    "public_header_icons": PublicHeaderIcons;
    "public_header_hidden": Array<string>;
};

export type PublicPlatformSettingsResponse = {
    "data": PublicPlatformSettings;
};

export type PublicReferenceEntry = {
    "profession_ids"?: Array<number>;
    "paths"?: Array<OccupationPath>;
    "related_category_ids"?: Array<number>;
    "id": number;
    "registry_id": number | null;
    "code": string;
    "name": string;
    "description": string | null;
    "icon": string | null;
    "category_id"?: number;
    "category_key"?: string;
    "subcategory_id"?: number;
    "subcategory_code"?: string;
    "lpk"?: boolean;
    "sodra_k6"?: string;
    "parent_id": number | null;
    "parent_kind": string | null;
    "sort_order": number;
    "is_active": boolean;
    "active": boolean;
    "created_at": string | null;
    "updated_at": string | null;
};

export type PublicReferencePage = {
    "data": Array<PublicReferenceEntry>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type PublicScreeningQuestion = {
    "id"?: number | string;
    "label": string;
    "type": "text" | "textarea" | "number" | "boolean" | "single" | "multiple";
    "required"?: boolean;
    "max_length"?: number | null;
    "min"?: number | string | null;
    "max"?: number | string | null;
    "choices"?: Array<string>;
};

export type PublishedLegalContentResponse = {
    "data": {
        "title": string;
        "slug": string;
        "locale": string;
        "body": string;
        "body_document": Record<string, unknown> | null;
        "version"?: string;
    };
};

export type ReadNotificationResponse = {
    "data": {
        "read": boolean;
    };
};

export type RecruitmentDocument = {
    "id": number;
    "purpose": "job_description" | "test_assignment" | "screening_questions" | "cover_letter" | "screening_answers" | "interview_prep" | "interview_instructions" | "task_brief" | "scorecard" | "offer" | "talent_note" | "report";
    "name": string;
    "mime": string;
    "size_bytes": number;
    "can_update": boolean;
    "can_delete": boolean;
    "created_at": string;
    "download_url": string;
};

export type RecruitmentDocumentMeta = PageMeta & {
    "purposes": Array<string>;
};

export type RecruitmentDocumentPage = {
    "data": Array<RecruitmentDocument>;
    "links": PageLinks;
    "meta": RecruitmentDocumentMeta;
};

export type RecruitmentDocumentResponse = {
    "data": RecruitmentDocument;
};

export type RecruitmentDocumentUpdate = {
    "name": string;
};

export type RecruitmentPipelineCard = EmployerApplication & {
    "allowed_stage_keys": Array<string>;
};

export type RecruitmentPipelineResponse = {
    "data": Array<RecruitmentPipelineStage & {
        "count": number;
        "applications": Array<RecruitmentPipelineCard>;
    }>;
    "meta": {
        "can_manage_stages": boolean;
        "can_move_cards": boolean;
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type RecruitmentPipelineStage = {
    "key": string;
    "name": string;
    "public_status": string | null;
    "status_key": string;
};

export type RecruitmentPipelineStagesInput = {
    "stages": Array<{
        "key": string;
        "name": string;
        "public_status"?: string | null;
    }>;
};

export type RecruitmentPipelineStagesResponse = {
    "data": Array<RecruitmentPipelineStage>;
};

export type RegistrationResponse = {
    "user": {
        "id": number;
        "name": string;
        "email": string;
        "email_verified_at": string | null;
        "first_name": string;
        "last_name": string | null;
        "preferred_locale": string | null;
        "country_code": string | null;
        "created_at": string;
        "updated_at": string;
        "role": string;
        "avatar_url"?: string;
        "company": Record<string, unknown> | null;
        "skills"?: Array<{
            "id": number;
            "name": string;
            "pivot"?: {
                "proficiency": string | null;
                "years_of_experience": number | null;
            };
        }>;
        "cabinet": string;
        "admin_level": string | null;
        "abilities": Array<string>;
    };
    "verification_failed"?: boolean;
};

export type RenameCandidateSearchInput = {
    "name": string;
    "company_id"?: number;
};

export type RenameSavedSearchInput = {
    "title": string;
};

export type ResumeAccessEvent = {
    "id": number;
    "company": string | null;
    "kind": "resume_view" | "resume_download";
    "created_at": string;
};

export type ResumeAccessHistoryResponse = {
    "data": Array<ResumeAccessEvent>;
    "next_cursor": string | null;
};

export type ResumeAccessSummary = {
    "company": string | null;
    "kind": string;
    "created_at": string;
};

export type ResumeBuilderContent = {
    "name": string;
    "headline"?: string | null;
    "contacts"?: string | null;
    "summary"?: string | null;
    "experience"?: string | null;
    "education"?: string | null;
    "skills"?: string | null;
    "languages"?: string | null;
    "certifications"?: string | null;
    "formatted"?: Record<string, unknown>;
};

export type ResumeDraftPreview = {
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "language": string;
    "template": "classic" | "modern" | "compact";
    "content": ResumeBuilderContent;
};

export type ResumeGrantCompany = {
    "id": number;
    "name": string;
};

export type ResumeMetadata = {
    "title"?: string;
    "language"?: string;
    "visibility"?: "private" | "applications_only" | "discoverable" | "applications" | "shared";
    "is_default"?: boolean;
    "is_primary"?: boolean;
};

export type SavedJobSearch = {
    "id": number;
    "filter_labels"?: Array<JobFilterLabel>;
    "title": string;
    "filters": Record<string, unknown>;
    "created_at": string | null;
};

export type SavedJobSearchPage = {
    "data": Array<SavedJobSearch>;
    "links": PageLinks;
    "meta": PageMeta;
};

export type SavedJobSearchResponse = {
    "data": SavedJobSearch;
};

export type ScheduleInterviewInput = InterviewScheduleInput & {
    "application_id": number;
};

export type SignInOption = {
    "cabinet": string;
    "email": string;
    "password": string;
};

export type SignInOptionsResponse = {
    "data": Array<SignInOption>;
};

export type SimilarJobsResponse = {
    "data": Array<PublicHomeJob>;
};

export type StorageState = {
    "driver"?: string;
    "status": string;
    "size_bytes": number | null;
};

export type SubmittedApplicationJob = {
    "id": number;
    "title": string;
    "slug": string;
    "location": string | null;
    "status": string;
    "company": ApplicationRecipient | null;
};

export type SystemDatasetStatus = {
    "complete": boolean;
    "datasets": Array<SystemDatasetStatusEntry>;
};

export type SystemDatasetStatusEntry = {
    "code": string;
    "version": string | null;
    "expected": number;
    "present": number;
    "missing": Array<string>;
};

export type SystemDatasetStatusResponse = {
    "data": SystemDatasetStatus;
};

export type SystemDatasetSyncRequest = {
    "revision": string;
};

export type SystemDatasetSyncResponse = {
    "data": {
        "code": string;
        "revision": string;
        "expected": number;
        "present": number;
        "missing": Array<string>;
        "inserted": Array<string>;
    };
};

export type TaxonomyDataset = {
    "version": string;
    "checksum": string;
    "imported_at": string;
};

export type TaxonomyEntry = PublicReferenceEntry & {
    "kind": string;
    "jobs_count"?: number;
    "children_count"?: number;
    "is_essential"?: boolean;
    "relationship"?: string;
    "aliases"?: Array<{
        "name": string;
        "kind": string;
        "locale": string;
    }>;
    "classifications"?: Array<{
        "source": string;
        "version": string | null;
        "code": string | null;
        "uri": string | null;
        "isco_code": string;
    }>;
};

export type TaxonomyEntryPage = {
    "data": Array<TaxonomyEntry>;
    "meta": {
        "current_page": number;
        "last_page": number;
        "total": number;
    };
};

export type TaxonomyEntryResponse = {
    "data": TaxonomyEntry;
};

export type TranslationAuditCounts = {
    "total": number;
    "translated": number;
    "missing": number;
    "outdated": number;
    "published": number;
};

export type TranslationAuditDomain = {
    "domain": "frontend" | "backend" | "shared" | "enums" | "validation" | "emails" | "notifications" | "documents" | "dictionaries" | "seo" | "vendor";
    "total": number;
    "translated": number;
    "missing": number;
    "outdated": number;
    "published": number;
};

export type TranslationAuditPublication = {
    "version": number;
    "published_at": string | null;
    "translated_keys": number;
};

export type TranslationAuditResponse = {
    "data": {
        "locale": string;
        "counts": TranslationAuditCounts;
        "domains": Array<TranslationAuditDomain>;
        "registry_available": boolean;
        "unreferenced_candidates": number | null;
        "publications": Array<TranslationAuditPublication>;
    };
};

export type TranslationEntry = {
    "locale": string;
    "key": string;
    "group": string;
    "domain": "frontend" | "backend" | "shared" | "enums" | "validation" | "emails" | "notifications" | "documents" | "dictionaries" | "seo" | "vendor";
    "status": "missing" | "draft" | "machine_translated" | "needs_review" | "approved" | "published" | "outdated" | "rejected";
    "source": "language_file" | "manual" | "imported" | "machine_translation" | "translation_memory" | null;
    "source_text": string;
    "text": string | null;
    "published_text": string | null;
    "revision": number;
    "namespace": string | null;
    "source_locale": string | null;
    "source_hash": string;
    "message_format": "plain_text" | "laravel_message" | "laravel_plural" | "vue_message";
    "usage_locations": Array<TranslationUsageLocation>;
    "reference_status": "static" | "dynamic" | "unknown";
    "comment": string | null;
    "updated_at": string | null;
    "updated_by": number | null;
    "reviewed_by": number | null;
    "published_at": string | null;
    "author"?: AvatarPerson | null;
};

export type TranslationMemoryMatch = {
    "key": string;
    "domain": "frontend" | "backend" | "shared" | "enums" | "validation" | "emails" | "notifications" | "documents" | "dictionaries" | "seo" | "vendor";
    "source_text": string;
    "target_text": string;
    "match"?: "exact" | "similar";
    "score"?: number;
};

export type TranslationMemorySearchInput = {
    "target_locale": string;
    "source_text": string;
    "domain"?: "frontend" | "backend" | "shared" | "enums" | "validation" | "emails" | "notifications" | "documents" | "dictionaries" | "seo" | "vendor" | null;
    "include_similar"?: boolean;
};

export type TranslationMemorySearchResponse = {
    "data": Array<TranslationMemoryMatch>;
};

export type TranslationProviderSettingsInput = {
    "enabled": boolean;
    "password"?: string | null;
};

export type TranslationProviderSettingsResponse = {
    "data": {
        "provider": string;
        "storage_ready": boolean;
        "enabled": boolean;
        "configured": boolean;
        "uses_environment": boolean;
        "has_stored_key": boolean;
        "environment_configured": boolean;
        "managed": boolean;
    };
};

export type TranslationUsageLocation = {
    "file": string;
    "line": number;
    "kind": "static" | "group" | "dynamic";
};

export type TwoFactorResponse = {
    "data": {
        "enabled": boolean;
        "secret"?: string;
        "recovery_codes"?: Array<string>;
    };
};

export type UpdateInterviewInput = InterviewScheduleInput & {
    "status"?: string;
};

export type UztResults = {
    "total": number;
    "last_page": number;
    "data": Array<UztVacancy>;
};

export type UztVacancy = {
    "number": string;
    "filter_labels"?: Array<string>;
    "title": string;
    "employer": string;
    "municipality": string;
    "summary": string;
    "pay": string | null;
    "pay_basis": string | null;
    "currency": string | null;
    "lpk": string | null;
    "sodra_k6": string | null;
    "expires_on": string;
    "url": string;
    "source_url": string;
    "license_url": string;
};

export type WorkAchievementItems = Array<string>;

export type WorkExperienceDetails = {
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "specialization_id"?: number | null;
    "position_code"?: string | null;
    "company_name"?: string;
    "job_title"?: string;
    "employment_type"?: number | null;
    "employment_type_id"?: number | null;
    "job_type_id"?: number | null;
    "country_code"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "country"?: string | null;
    "city"?: string | null;
    "start_date"?: string | null;
    "end_date"?: string | null;
    "currently_working"?: boolean | null;
    "description"?: string | null;
    "responsibilities"?: string | null;
    "achievements"?: string | null;
    "achievement_items"?: WorkAchievementItems;
    "description_document"?: Record<string, unknown> | null;
    "responsibilities_document"?: Record<string, unknown> | null;
    "achievements_document"?: Record<string, unknown> | null;
    "skills"?: WorkExperienceSkillIds | null;
    "skill_ids"?: WorkExperienceSkillIds | null;
};

export type WorkExperienceInput = {
    "category_key"?: string | null;
    "subcategory_code"?: string | null;
    "profession_code"?: string | null;
    "specialization_id"?: number | null;
    "position_code"?: string | null;
    "company_name"?: string;
    "job_title"?: string;
    "employment_type"?: number | null;
    "employment_type_id"?: number | null;
    "job_type_id"?: number | null;
    "country_code"?: string | null;
    "region_id"?: number | null;
    "city_id"?: number | null;
    "country"?: string | null;
    "city"?: string | null;
    "start_date"?: string | null;
    "end_date"?: string | null;
    "currently_working"?: boolean | null;
    "description"?: string | null;
    "responsibilities"?: string | null;
    "achievements"?: WorkAchievementItems | string | null;
    "achievement_items"?: WorkAchievementItems | null;
    "description_document"?: Record<string, unknown> | null;
    "responsibilities_document"?: Record<string, unknown> | null;
    "achievements_document"?: Record<string, unknown> | null;
    "skills"?: WorkExperienceSkillIds | null;
    "skill_ids"?: WorkExperienceSkillIds | null;
};

export type WorkExperienceOrderRequest = {
    "ids": Array<number>;
};

export type WorkExperienceOrderResponse = {
    "data": {
        "saved": boolean;
    };
};

export type WorkExperienceSkillIds = Array<number>;
