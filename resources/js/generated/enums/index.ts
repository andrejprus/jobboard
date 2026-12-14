// Сгенерировано командой php tools/enums/generate.php.

import { TranslationPermission } from './bootstrap.ts';
export { LocaleDirection, TranslationPermission } from './bootstrap.ts';

export const AccountStatus = {
    Active: "active",
    Blocked: "blocked",
} as const;
export type AccountStatus = (typeof AccountStatus)[keyof typeof AccountStatus];

export const AdminLevel = {
    Owner: "owner",
    Moderator: "moderator",
    Technical: "technical",
    Analyst: "analyst",
    Translator: "translator",
    TranslationReviewer: "translation_reviewer",
    TranslationManager: "translation_manager",
} as const;
export type AdminLevel = (typeof AdminLevel)[keyof typeof AdminLevel];

export const ApplicationMethod = {
    Internal: "internal",
    External: "external",
} as const;
export type ApplicationMethod = (typeof ApplicationMethod)[keyof typeof ApplicationMethod];

export const ApplicationStatus = {
    Sent: "sent",
    Pending: "pending",
    Viewed: "viewed",
    Reviewed: "reviewed",
    Shortlisted: "shortlisted",
    Interview: "interview",
    Offer: "offer",
    OfferAccepted: "offer_accepted",
    Hired: "hired",
    Rejected: "rejected",
    Closed: "closed",
    Withdrawn: "withdrawn",
} as const;
export type ApplicationStatus = (typeof ApplicationStatus)[keyof typeof ApplicationStatus];

export const ApplicationSubmissionFailure = {
    Closed: "closed",
    External: "external",
    Duplicate: "duplicate",
} as const;
export type ApplicationSubmissionFailure = (typeof ApplicationSubmissionFailure)[keyof typeof ApplicationSubmissionFailure];

export const AuthenticationAttempt = {
    SignIn: "login",
    Register: "register",
    RequestPasswordReset: "forgot",
    ResetPassword: "reset",
    VerifyEmail: "verify-email",
    SecondFactor: "two-factor",
    SecondFactorSettings: "two-factor-settings",
} as const;
export type AuthenticationAttempt = (typeof AuthenticationAttempt)[keyof typeof AuthenticationAttempt];

export const BusinessModule = {
    Identity: "identity",
    Users: "users",
    Avatars: "avatars",
    Media: "media",
    Icons: "icons",
    Administration: "administration",
    Candidates: "candidates",
    CandidateProfiles: "candidate-profiles",
    Companies: "companies",
    CompanyTeams: "company-teams",
    Jobs: "jobs",
    JobCategories: "job-categories",
    Skills: "skills",
    Education: "education",
    Certifications: "certifications",
    Resumes: "resumes",
    Applications: "applications",
    Recruitment: "recruitment",
    AtsPipeline: "ats-pipeline",
    CandidateMatching: "candidate-matching",
    TalentPools: "talent-pools",
    Interviews: "interviews",
    JobOffers: "job-offers",
    Tasks: "tasks",
    Messaging: "messaging",
    Notifications: "notifications",
    SavedSearches: "saved-searches",
    Favorites: "favorites",
    Analytics: "analytics",
    Reports: "reports",
    Moderation: "moderation",
    Verification: "verification",
    Localization: "localization",
    TranslationManagement: "translation-management",
    Settings: "settings",
    Security: "security",
    Audit: "audit",
    Integrations: "integrations",
    SystemHealth: "system-health",
    System: "system",
    ContentManagement: "content-management",
    Geography: "geography",
    Seo: "seo",
} as const;
export type BusinessModule = (typeof BusinessModule)[keyof typeof BusinessModule];

export const Cabinet = {
    Candidate: "candidate",
    Employer: "employer",
    Admin: "admin",
} as const;
export type Cabinet = (typeof Cabinet)[keyof typeof Cabinet];

export const CandidateActivityKind = {
    ApplicationInvite: "application_invite",
    ProfileView: "profile_view",
    ResumeDownload: "resume_download",
    ResumeView: "resume_view",
} as const;
export type CandidateActivityKind = (typeof CandidateActivityKind)[keyof typeof CandidateActivityKind];

export const CandidateAdminStatus = {
    Active: "active",
    Blocked: "blocked",
    Hidden: "hidden",
} as const;
export type CandidateAdminStatus = (typeof CandidateAdminStatus)[keyof typeof CandidateAdminStatus];

export const CandidateApplicationGroup = {
    Active: "active",
    InReview: "in_review",
} as const;
export type CandidateApplicationGroup = (typeof CandidateApplicationGroup)[keyof typeof CandidateApplicationGroup];

export const CandidateApplicationStatus = {
    Submitted: "submitted",
    Reviewing: "reviewing",
    Shortlisted: "shortlisted",
    Interview: "interview",
    Offer: "offer",
    Hired: "hired",
    Rejected: "rejected",
    Withdrawn: "withdrawn",
    Closed: "closed",
} as const;
export type CandidateApplicationStatus = (typeof CandidateApplicationStatus)[keyof typeof CandidateApplicationStatus];

export const CandidateSearchMode = {
    Keyword: "keyword",
    Boolean: "boolean",
} as const;
export type CandidateSearchMode = (typeof CandidateSearchMode)[keyof typeof CandidateSearchMode];

export const CompanyCatalogSort = {
    Id: "id",
    Name: "name",
    CreatedAt: "created_at",
} as const;
export type CompanyCatalogSort = (typeof CompanyCatalogSort)[keyof typeof CompanyCatalogSort];

export const CompanyContactKind = {
    GeneralEmail: "general_email",
    GeneralPhone: "general_phone",
    HrEmail: "hr_email",
    HrPhone: "hr_phone",
    RecruitmentEmail: "recruitment_email",
    RecruitmentPhone: "recruitment_phone",
    SupportEmail: "support_email",
    SupportPhone: "support_phone",
} as const;
export type CompanyContactKind = (typeof CompanyContactKind)[keyof typeof CompanyContactKind];

export const CompanyContactMethod = {
    Email: "email",
    Phone: "phone",
    PlatformMessage: "platform_message",
    ContactForm: "contact_form",
    ExternalWebsite: "external_website",
} as const;
export type CompanyContactMethod = (typeof CompanyContactMethod)[keyof typeof CompanyContactMethod];

export const CompanyDocumentType = {
    Presentation: "presentation",
    Brochure: "brochure",
    Registration: "registration_document",
    BusinessLicense: "business_license",
    TaxRegistration: "tax_registration_document",
    Verification: "verification_document",
    Certificate: "certificate",
    Policy: "policy",
    Recruitment: "recruitment_document",
    Onboarding: "onboarding_document",
    Report: "report",
    ContractTemplate: "contract_template",
    Other: "other",
} as const;
export type CompanyDocumentType = (typeof CompanyDocumentType)[keyof typeof CompanyDocumentType];

export const CompanyDocumentVisibility = {
    Public: "public",
    Members: "company_members",
    Recruiters: "authorized_recruiters",
    Administrators: "authorized_administrators",
    Private: "private",
} as const;
export type CompanyDocumentVisibility = (typeof CompanyDocumentVisibility)[keyof typeof CompanyDocumentVisibility];

export const CompanyInvitationStatus = {
    Pending: "pending",
    Accepted: "accepted",
    Expired: "expired",
    Revoked: "revoked",
} as const;
export type CompanyInvitationStatus = (typeof CompanyInvitationStatus)[keyof typeof CompanyInvitationStatus];

export const CompanyLanguageUsage = {
    InternalCommunication: "internal_communication",
    CustomerCommunication: "customer_communication",
    Recruitment: "recruitment",
    Documentation: "documentation",
    Management: "management",
    InternationalOperations: "international_operations",
} as const;
export type CompanyLanguageUsage = (typeof CompanyLanguageUsage)[keyof typeof CompanyLanguageUsage];

export const CompanyLocationType = {
    Headquarters: "headquarters",
    RegionalOffice: "regional_office",
    Branch: "branch",
    Store: "store",
    Warehouse: "warehouse",
    Factory: "factory",
    Laboratory: "laboratory",
    ResearchCenter: "research_center",
    Coworking: "coworking",
    ServiceCenter: "service_center",
    DistributionCenter: "distribution_center",
    Restaurant: "restaurant",
    Hotel: "hotel",
    Other: "other",
} as const;
export type CompanyLocationType = (typeof CompanyLocationType)[keyof typeof CompanyLocationType];

export const CompanyMediaType = {
    Logo: "logo",
    Cover: "cover",
    Office: "office",
    Team: "team",
    Workplace: "workplace",
    Equipment: "equipment",
    Production: "production",
    Event: "event",
    Product: "product",
} as const;
export type CompanyMediaType = (typeof CompanyMediaType)[keyof typeof CompanyMediaType];

export const CompanyMembershipStatus = {
    Invited: "invited",
    Active: "active",
    Suspended: "suspended",
    Inactive: "inactive",
    Removed: "removed",
} as const;
export type CompanyMembershipStatus = (typeof CompanyMembershipStatus)[keyof typeof CompanyMembershipStatus];

export const CompanyPermission = {
    JobsView: "jobs.view",
    JobsManage: "jobs.manage",
    ApplicationsView: "applications.view",
    ApplicationsManage: "applications.manage",
    CandidatesSearch: "candidates.search",
    CompanyManage: "company.manage",
    TeamManage: "team.manage",
    AnalyticsView: "analytics.view",
    InterviewsManage: "interviews.manage",
    NotesView: "notes.view",
    ScorecardsWrite: "scorecards.write",
    TasksManage: "tasks.manage",
    TalentManage: "talent.manage",
    StagesManage: "stages.manage",
    OffersView: "offers.view",
    OffersManage: "offers.manage",
    OffersApprove: "offers.approve",
} as const;
export type CompanyPermission = (typeof CompanyPermission)[keyof typeof CompanyPermission];

export const CompanyProfileVisibility = {
    Public: "public",
    AuthenticatedUsers: "authenticated_users",
    Private: "private",
} as const;
export type CompanyProfileVisibility = (typeof CompanyProfileVisibility)[keyof typeof CompanyProfileVisibility];

export const CompanyReviewAction = {
    Review: "review",
    Verify: "verify",
    Reject: "reject",
    RequestDocuments: "request_documents",
    Restrict: "restrict",
    Restore: "restore",
} as const;
export type CompanyReviewAction = (typeof CompanyReviewAction)[keyof typeof CompanyReviewAction];

export const CompanySize = {
    Solo: "solo",
    Micro: "micro",
    Small: "small",
    Medium: "medium",
    Large: "large",
    Enterprise: "enterprise",
    GlobalEnterprise: "global_enterprise",
    UnderTen: "0-9",
    TenToFortyNine: "10-49",
    FiftyToTwoHundredFortyNine: "50-249",
    AtLeastTwoHundredFifty: "250-plus",
} as const;
export type CompanySize = (typeof CompanySize)[keyof typeof CompanySize];

export const CompanyStatus = {
    Draft: "draft",
    Active: "active",
    Inactive: "inactive",
    Suspended: "suspended",
    Archived: "archived",
} as const;
export type CompanyStatus = (typeof CompanyStatus)[keyof typeof CompanyStatus];

export const CompanyType = {
    PrivateCompany: "private_company",
    PublicCompany: "public_company",
    GovernmentOrganization: "government_organization",
    MunicipalOrganization: "municipal_organization",
    NonprofitOrganization: "nonprofit_organization",
    EducationalInstitution: "educational_institution",
    HealthcareInstitution: "healthcare_institution",
    InternationalOrganization: "international_organization",
    SelfEmployed: "self_employed",
    RecruitmentAgency: "recruitment_agency",
    StaffingAgency: "staffing_agency",
    Other: "other",
} as const;
export type CompanyType = (typeof CompanyType)[keyof typeof CompanyType];

export const CompanyVerificationStatus = {
    Unverified: "unverified",
    UnderReview: "under_review",
    AdditionalInformationRequired: "additional_information_required",
    Revoked: "revoked",
    Pending: "pending",
    DocumentsRequested: "documents_requested",
    Verified: "verified",
    Rejected: "rejected",
} as const;
export type CompanyVerificationStatus = (typeof CompanyVerificationStatus)[keyof typeof CompanyVerificationStatus];

export const ContactMessageCategory = {
    General: "general",
    Account: "account",
    Vacancy: "vacancy",
    Content: "content",
    Privacy: "privacy",
    Accessibility: "accessibility",
} as const;
export type ContactMessageCategory = (typeof ContactMessageCategory)[keyof typeof ContactMessageCategory];

export const ContactMessageStatus = {
    Open: "open",
    Resolved: "resolved",
} as const;
export type ContactMessageStatus = (typeof ContactMessageStatus)[keyof typeof ContactMessageStatus];

export const DashboardPeriod = {
    Today: "today",
    Week: "week",
    Month: "month",
    Year: "year",
    All: "all",
} as const;
export type DashboardPeriod = (typeof DashboardPeriod)[keyof typeof DashboardPeriod];

export const DeviceTokenAbility = {
    AccountRead: "account:read",
    CandidateRead: "candidate:read",
    CandidateWrite: "candidate:write",
    EmployerRead: "employer:read",
    EmployerWrite: "employer:write",
    AdminRead: "admin:read",
    AdminWrite: "admin:write",
} as const;
export type DeviceTokenAbility = (typeof DeviceTokenAbility)[keyof typeof DeviceTokenAbility];

export const DictionaryTranslationField = {
    Name: "name",
    Description: "description",
} as const;
export type DictionaryTranslationField = (typeof DictionaryTranslationField)[keyof typeof DictionaryTranslationField];

export const DigestFrequency = {
    Off: "off",
    Daily: "daily",
    Weekly: "weekly",
} as const;
export type DigestFrequency = (typeof DigestFrequency)[keyof typeof DigestFrequency];

export const DocumentPurpose = {
    JobDescription: "job_description",
    TestAssignment: "test_assignment",
    ScreeningQuestions: "screening_questions",
    CoverLetter: "cover_letter",
    ScreeningAnswers: "screening_answers",
    InterviewPrep: "interview_prep",
    InterviewInstructions: "interview_instructions",
    TaskBrief: "task_brief",
    Scorecard: "scorecard",
    Offer: "offer",
    TalentNote: "talent_note",
    Report: "report",
} as const;
export type DocumentPurpose = (typeof DocumentPurpose)[keyof typeof DocumentPurpose];

export const DocumentSubject = {
    Job: "job",
    Application: "application",
    Interview: "interview",
    Task: "task",
    Scorecard: "scorecard",
    Offer: "offer",
    TalentEntry: "talent_entry",
    Report: "report",
} as const;
export type DocumentSubject = (typeof DocumentSubject)[keyof typeof DocumentSubject];

export const ExportFormat = {
    Json: "json",
    Csv: "csv",
    Xlsx: "xlsx",
    Pdf: "pdf",
} as const;
export type ExportFormat = (typeof ExportFormat)[keyof typeof ExportFormat];

export const HiringStageDurationUnit = {
    Minutes: "minutes",
    Hours: "hours",
    Days: "days",
    Weeks: "weeks",
} as const;
export type HiringStageDurationUnit = (typeof HiringStageDurationUnit)[keyof typeof HiringStageDurationUnit];

export const IndexingStatus = {
    Pending: "pending",
    Processing: "processing",
    Sent: "sent",
    Failed: "failed",
    Superseded: "superseded",
} as const;
export type IndexingStatus = (typeof IndexingStatus)[keyof typeof IndexingStatus];

export const IndexingType = {
    Updated: "URL_UPDATED",
    Deleted: "URL_DELETED",
} as const;
export type IndexingType = (typeof IndexingType)[keyof typeof IndexingType];

export const InterviewFormat = {
    Remote: "remote",
    Onsite: "onsite",
    Phone: "phone",
} as const;
export type InterviewFormat = (typeof InterviewFormat)[keyof typeof InterviewFormat];

export const InterviewResponse = {
    Accepted: "accepted",
    Declined: "declined",
    RescheduleRequested: "reschedule_requested",
} as const;
export type InterviewResponse = (typeof InterviewResponse)[keyof typeof InterviewResponse];

export const InterviewStatus = {
    Invited: "invited",
    Accepted: "accepted",
    Declined: "declined",
    RescheduleRequested: "reschedule_requested",
    Cancelled: "cancelled",
    Completed: "completed",
} as const;
export type InterviewStatus = (typeof InterviewStatus)[keyof typeof InterviewStatus];

export const InterviewType = {
    Online: "online",
    Phone: "phone",
    Onsite: "onsite",
} as const;
export type InterviewType = (typeof InterviewType)[keyof typeof InterviewType];

export const JobAdminSort = {
    Id: "id",
    Title: "title",
    CreatedAt: "created_at",
    Status: "status",
} as const;
export type JobAdminSort = (typeof JobAdminSort)[keyof typeof JobAdminSort];

export const JobCommand = {
    Publish: "publish",
    Pause: "pause",
    Extend: "extend",
    Close: "close",
    Archive: "archive",
    Copy: "copy",
} as const;
export type JobCommand = (typeof JobCommand)[keyof typeof JobCommand];

export const JobContactVisibility = {
    Hidden: "hidden",
    Internal: "internal",
    Public: "public",
} as const;
export type JobContactVisibility = (typeof JobContactVisibility)[keyof typeof JobContactVisibility];

export const JobDateFilter = {
    Day: 1,
    Week: 7,
    Month: 30,
} as const;
export type JobDateFilter = (typeof JobDateFilter)[keyof typeof JobDateFilter];

export const JobDiscoveryKind = {
    Categories: "categories",
    Subcategories: "subcategories",
    Professions: "professions",
    Countries: "countries",
    Regions: "regions",
    Cities: "cities",
} as const;
export type JobDiscoveryKind = (typeof JobDiscoveryKind)[keyof typeof JobDiscoveryKind];

export const JobDraftStatus = {
    Draft: "draft",
    Published: "published",
    Editing: "editing",
} as const;
export type JobDraftStatus = (typeof JobDraftStatus)[keyof typeof JobDraftStatus];

export const JobFormIntent = {
    Publish: "publish",
    Save: "save",
} as const;
export type JobFormIntent = (typeof JobFormIntent)[keyof typeof JobFormIntent];

export const JobLifecycle = {
    Active: "active",
    Draft: "draft",
    Paused: "paused",
    Closed: "closed",
    Archived: "archived",
    Expired: "expired",
} as const;
export type JobLifecycle = (typeof JobLifecycle)[keyof typeof JobLifecycle];

export const JobManagementSort = {
    PublishedAt: "published_at",
    ExpiresAt: "expires_at",
    Title: "title",
    ViewsCount: "views_count",
    ApplicationsCount: "applications_count",
    Priority: "priority",
} as const;
export type JobManagementSort = (typeof JobManagementSort)[keyof typeof JobManagementSort];

export const JobModerationDecision = {
    Approve: "approve",
    Reject: "reject",
    RequestCorrections: "request_corrections",
    Hide: "hide",
    Archive: "archive",
} as const;
export type JobModerationDecision = (typeof JobModerationDecision)[keyof typeof JobModerationDecision];

export const JobPriority = {
    Low: "low",
    Normal: "normal",
    High: "high",
    Urgent: "urgent",
} as const;
export type JobPriority = (typeof JobPriority)[keyof typeof JobPriority];

export const JobScheduleType = {
    Fixed: "fixed",
    Flexible: "flexible",
    Shift: "shift",
    Rotating: "rotating",
    NightShift: "night_shift",
    Weekend: "weekend",
    CompressedWorkweek: "compressed_workweek",
    IndividualSchedule: "individual_schedule",
    OnCall: "on_call",
} as const;
export type JobScheduleType = (typeof JobScheduleType)[keyof typeof JobScheduleType];

export const JobSearchSort = {
    Relevance: "relevance",
    Latest: "latest",
    Oldest: "oldest",
    SalaryAsc: "salary_asc",
    SalaryDesc: "salary_desc",
} as const;
export type JobSearchSort = (typeof JobSearchSort)[keyof typeof JobSearchSort];

export const JobSearchStatus = {
    ActiveSearch: "active_search",
    OpenToOffers: "open_to_offers",
    TemporarilyUnavailable: "temporarily_unavailable",
    NotInterested: "not_interested",
} as const;
export type JobSearchStatus = (typeof JobSearchStatus)[keyof typeof JobSearchStatus];

export const JobStatus = {
    Active: "active",
    Closed: "closed",
} as const;
export type JobStatus = (typeof JobStatus)[keyof typeof JobStatus];

export const JobWorkMode = {
    Office: "office",
    Hybrid: "hybrid",
    Remote: "remote",
} as const;
export type JobWorkMode = (typeof JobWorkMode)[keyof typeof JobWorkMode];

export const LanguageProficiency = {
    A1: "A1",
    A2: "A2",
    B1: "B1",
    B2: "B2",
    C1: "C1",
    C2: "C2",
    Native: "native",
} as const;
export type LanguageProficiency = (typeof LanguageProficiency)[keyof typeof LanguageProficiency];

export const LocationKind = {
    Country: "country",
    Region: "region",
    City: "city",
} as const;
export type LocationKind = (typeof LocationKind)[keyof typeof LocationKind];

export const LocationSort = {
    Default: "default",
    Name: "name",
} as const;
export type LocationSort = (typeof LocationSort)[keyof typeof LocationSort];

export const MatchingSalaryPeriod = {
    Hour: "hour",
    Day: "day",
    Week: "week",
    Month: "month",
    Year: "year",
} as const;
export type MatchingSalaryPeriod = (typeof MatchingSalaryPeriod)[keyof typeof MatchingSalaryPeriod];

export const ModerationStatus = {
    Approved: "approved",
    Hidden: "hidden",
    Rejected: "rejected",
    CorrectionsRequested: "corrections_requested",
} as const;
export type ModerationStatus = (typeof ModerationStatus)[keyof typeof ModerationStatus];

export const NotificationCategory = {
    Applications: "applications",
    Jobs: "jobs",
    Messages: "messages",
    Interviews: "interviews",
    Recommendations: "recommendations",
    SavedSearches: "saved_searches",
    Security: "security",
    System: "system",
} as const;
export type NotificationCategory = (typeof NotificationCategory)[keyof typeof NotificationCategory];

export const OccupationAliasKind = {
    Exact: "exact",
    Alternative: "alternative",
    Abbreviation: "abbreviation",
    Historical: "historical",
    Local: "local",
} as const;
export type OccupationAliasKind = (typeof OccupationAliasKind)[keyof typeof OccupationAliasKind];

export const OccupationLinkKind = {
    Category: "category",
    EssentialSkill: "essential_skill",
    OptionalSkill: "optional_skill",
    Certification: "certification",
    Industry: "industry",
    Classification: "classification",
    Broader: "broader",
    Related: "related",
} as const;
export type OccupationLinkKind = (typeof OccupationLinkKind)[keyof typeof OccupationLinkKind];

export const OfferAction = {
    Submit: "submit",
    Approve: "approve",
    ReturnToDraft: "return",
    Send: "send",
    Withdraw: "withdraw",
} as const;
export type OfferAction = (typeof OfferAction)[keyof typeof OfferAction];

export const OfferResponse = {
    Accept: "accept",
    Decline: "decline",
} as const;
export type OfferResponse = (typeof OfferResponse)[keyof typeof OfferResponse];

export const OfferStatus = {
    Draft: "draft",
    Pending: "pending",
    Approved: "approved",
    Sent: "sent",
    Accepted: "accepted",
    Declined: "declined",
    Expired: "expired",
    Withdrawn: "withdrawn",
} as const;
export type OfferStatus = (typeof OfferStatus)[keyof typeof OfferStatus];

export const OnboardingOperation = {
    Visit: "visit",
    Skip: "skip",
    Review: "review",
    Finish: "finish",
} as const;
export type OnboardingOperation = (typeof OnboardingOperation)[keyof typeof OnboardingOperation];

export const OnboardingStep = {
    Identity: "identity",
    Profession: "profession",
    Skills: "skills",
    Location: "location",
    Preferences: "preferences",
    Salary: "salary",
    Resume: "resume",
    Privacy: "privacy",
    Company: "company",
    Legal: "legal",
    Office: "office",
    Industry: "industry",
    Size: "size",
    Logo: "logo",
    Description: "description",
    Team: "team",
    Verification: "verification",
    Vacancy: "vacancy",
} as const;
export type OnboardingStep = (typeof OnboardingStep)[keyof typeof OnboardingStep];

export const OnboardingStepState = {
    Pending: "pending",
    Done: "done",
    Skipped: "skipped",
    Submitted: "submitted",
    Unavailable: "unavailable",
} as const;
export type OnboardingStepState = (typeof OnboardingStepState)[keyof typeof OnboardingStepState];

export const PartnerFeed = {
    Nva: "LV",
    JobStream: "SE",
} as const;
export type PartnerFeed = (typeof PartnerFeed)[keyof typeof PartnerFeed];

export const PrivacyRequestKind = {
    Export: "export",
    Deletion: "deletion",
} as const;
export type PrivacyRequestKind = (typeof PrivacyRequestKind)[keyof typeof PrivacyRequestKind];

export const PrivacyRequestStatus = {
    Pending: "pending",
    Approved: "approved",
    Rejected: "rejected",
    Completed: "completed",
} as const;
export type PrivacyRequestStatus = (typeof PrivacyRequestStatus)[keyof typeof PrivacyRequestStatus];

export const ProbationPeriodUnit = {
    Days: "days",
    Weeks: "weeks",
    Months: "months",
} as const;
export type ProbationPeriodUnit = (typeof ProbationPeriodUnit)[keyof typeof ProbationPeriodUnit];

export const ProfessionSuggestionStatus = {
    Pending: "pending",
    Approved: "approved",
    Rejected: "rejected",
} as const;
export type ProfessionSuggestionStatus = (typeof ProfessionSuggestionStatus)[keyof typeof ProfessionSuggestionStatus];

export const ProfileAudience = {
    Public: "public",
    VerifiedEmployers: "verified_employers",
    ApplicationsOnly: "applications_only",
    Private: "private",
    LegacyEmployers: "employers",
    LegacyVerified: "verified",
    LegacyApplied: "applied",
    Inherit: "inherit",
} as const;
export type ProfileAudience = (typeof ProfileAudience)[keyof typeof ProfileAudience];

export const ProfileEntryType = {
    Work: "work",
    Education: "education",
    Certificate: "certificate",
    Language: "language",
    Skill: "skill",
    Portfolio: "portfolio",
} as const;
export type ProfileEntryType = (typeof ProfileEntryType)[keyof typeof ProfileEntryType];

export const PublicEnumGroup = {
    CompanySize: "company_size",
    JobSearchStatus: "job_search_status",
    JobSearchSort: "job_search_sort",
    JobWorkMode: "work_mode",
    LanguageProficiency: "language_proficiency",
    ResumeTemplate: "resume_template",
    ResumeVisibility: "resume_visibility",
    SalaryPeriod: "salary_period",
} as const;
export type PublicEnumGroup = (typeof PublicEnumGroup)[keyof typeof PublicEnumGroup];

export const RecruitmentMetric = {
    ActiveJobs: "active_jobs",
    Jobs: "jobs",
    Views: "views",
    Saves: "saves",
    Applications: "applications",
    NewApplications: "new_applications",
    Candidates: "candidates",
    Interviews: "interviews",
    Offers: "offers",
    AcceptedOffers: "accepted_offers",
    Hires: "hires",
    Rejections: "rejections",
    TimeToHireDays: "time_to_hire_days",
    TimeToFillDays: "time_to_fill_days",
    ResponseHours: "response_hours",
    ApplicationResponseRate: "application_response_rate",
    ApplicationConversionRate: "application_conversion_rate",
    InterviewConversionRate: "interview_conversion_rate",
    OfferAcceptanceRate: "offer_acceptance_rate",
    HireConversionRate: "hire_conversion_rate",
} as const;
export type RecruitmentMetric = (typeof RecruitmentMetric)[keyof typeof RecruitmentMetric];

export const RecruitmentNotificationSource = {
    Activity: "event",
    Application: "application",
    Task: "task",
    Notice: "notice",
} as const;
export type RecruitmentNotificationSource = (typeof RecruitmentNotificationSource)[keyof typeof RecruitmentNotificationSource];

export const RecruitmentReportGroup = {
    Summary: "summary",
    Month: "month",
    Job: "job",
    Source: "source",
} as const;
export type RecruitmentReportGroup = (typeof RecruitmentReportGroup)[keyof typeof RecruitmentReportGroup];

export const ReferenceKind = {
    Categories: "categories",
    Skills: "skills",
    EmploymentTypes: "employment_types",
    Subcategories: "subcategories",
    Professions: "professions",
    Positions: "positions",
    ExperienceLevels: "experience_levels",
} as const;
export type ReferenceKind = (typeof ReferenceKind)[keyof typeof ReferenceKind];

export const RemoteWorkPreference = {
    Preferred: "preferred",
    Required: "required",
    NotPreferred: "not_preferred",
} as const;
export type RemoteWorkPreference = (typeof RemoteWorkPreference)[keyof typeof RemoteWorkPreference];

export const ReportPriority = {
    Low: "low",
    Normal: "normal",
    High: "high",
    Urgent: "urgent",
} as const;
export type ReportPriority = (typeof ReportPriority)[keyof typeof ReportPriority];

export const ReportReason = {
    Spam: "spam",
    Scam: "scam",
    Discrimination: "discrimination",
    Misleading: "misleading",
    Duplicate: "duplicate",
    Inappropriate: "inappropriate",
    Other: "other",
} as const;
export type ReportReason = (typeof ReportReason)[keyof typeof ReportReason];

export const ReportStatus = {
    Open: "open",
    Resolved: "resolved",
    Dismissed: "dismissed",
} as const;
export type ReportStatus = (typeof ReportStatus)[keyof typeof ReportStatus];

export const ReportTarget = {
    Job: "job",
    Company: "company",
    User: "user",
    Candidate: "candidate",
    Message: "message",
} as const;
export type ReportTarget = (typeof ReportTarget)[keyof typeof ReportTarget];

export const ResumeFormat = {
    Pdf: "pdf",
    Docx: "docx",
    Html: "html",
} as const;
export type ResumeFormat = (typeof ResumeFormat)[keyof typeof ResumeFormat];

export const ResumeTemplate = {
    Classic: "classic",
    Modern: "modern",
    Compact: "compact",
} as const;
export type ResumeTemplate = (typeof ResumeTemplate)[keyof typeof ResumeTemplate];

export const ResumeVisibility = {
    Private: "private",
    ApplicationsOnly: "applications_only",
    Discoverable: "discoverable",
    LegacyApplications: "applications",
    LegacyShared: "shared",
} as const;
export type ResumeVisibility = (typeof ResumeVisibility)[keyof typeof ResumeVisibility];

export const SalaryPaymentFrequency = {
    Weekly: "weekly",
    Biweekly: "biweekly",
    Monthly: "monthly",
    Other: "other",
} as const;
export type SalaryPaymentFrequency = (typeof SalaryPaymentFrequency)[keyof typeof SalaryPaymentFrequency];

export const SalaryPeriod = {
    Hourly: "hourly",
    Daily: "daily",
    Weekly: "weekly",
    Monthly: "monthly",
    Yearly: "yearly",
} as const;
export type SalaryPeriod = (typeof SalaryPeriod)[keyof typeof SalaryPeriod];

export const SalaryReviewFrequency = {
    Monthly: "monthly",
    Quarterly: "quarterly",
    Semiannually: "semiannually",
    Annually: "annually",
    Irregularly: "irregularly",
    Unspecified: "unspecified",
} as const;
export type SalaryReviewFrequency = (typeof SalaryReviewFrequency)[keyof typeof SalaryReviewFrequency];

export const SalaryTaxType = {
    Gross: "gross",
    Net: "net",
    Unknown: "unknown",
} as const;
export type SalaryTaxType = (typeof SalaryTaxType)[keyof typeof SalaryTaxType];

export const SalaryTransparency = {
    AlwaysDisclosed: "always_disclosed",
    PartiallyDisclosed: "partially_disclosed",
    DisclosedDuringRecruitment: "disclosed_during_recruitment",
    NotDisclosed: "not_disclosed",
    Unspecified: "unspecified",
} as const;
export type SalaryTransparency = (typeof SalaryTransparency)[keyof typeof SalaryTransparency];

export const SavedSearchKind = {
    Jobs: "jobs",
    Companies: "companies",
} as const;
export type SavedSearchKind = (typeof SavedSearchKind)[keyof typeof SavedSearchKind];

export const ScorecardRating = {
    One: 1,
    Two: 2,
    Three: 3,
    Four: 4,
    Five: 5,
} as const;
export type ScorecardRating = (typeof ScorecardRating)[keyof typeof ScorecardRating];

export const ScreeningQuestionType = {
    Text: "text",
    Textarea: "textarea",
    Number: "number",
    Boolean: "boolean",
    Single: "single",
    Multiple: "multiple",
} as const;
export type ScreeningQuestionType = (typeof ScreeningQuestionType)[keyof typeof ScreeningQuestionType];

export const SearchConsoleReport = {
    Query: "query",
    Page: "page",
    Country: "country",
    Device: "device",
    Sitemaps: "sitemaps",
} as const;
export type SearchConsoleReport = (typeof SearchConsoleReport)[keyof typeof SearchConsoleReport];

export const SecurityEventType = {
    LoginSucceeded: "login_succeeded",
    LoginFailed: "login_failed",
    Logout: "logout",
    AccountBlocked: "account_blocked",
    AccountUnblocked: "account_unblocked",
    TokenCreated: "token_created",
    TokenRevoked: "token_revoked",
    Lockout: "lockout",
    TwoFactorEnabled: "two_factor_enabled",
    TwoFactorDisabled: "two_factor_disabled",
    TwoFactorRecoveryChanged: "two_factor_recovery_changed",
} as const;
export type SecurityEventType = (typeof SecurityEventType)[keyof typeof SecurityEventType];

export const SeoRedirectStatus = {
    MovedPermanently: 301,
    Found: 302,
    TemporaryRedirect: 307,
    PermanentRedirect: 308,
} as const;
export type SeoRedirectStatus = (typeof SeoRedirectStatus)[keyof typeof SeoRedirectStatus];

export const SeoSection = {
    Settings: "settings",
    Templates: "templates",
    Metadata: "metadata",
    Landings: "landings",
    Redirects: "redirects",
} as const;
export type SeoSection = (typeof SeoSection)[keyof typeof SeoSection];

export const SeoTemplateType = {
    Home: "home",
    Jobs: "jobs",
    Job: "job",
    Companies: "companies",
    Company: "company",
    Categories: "categories",
    Category: "category",
    Locations: "locations",
    Location: "location",
    Landing: "landing",
    Page: "page",
} as const;
export type SeoTemplateType = (typeof SeoTemplateType)[keyof typeof SeoTemplateType];

export const SkillProficiency = {
    Beginner: "beginner",
    Intermediate: "intermediate",
    Advanced: "advanced",
    Expert: "expert",
} as const;
export type SkillProficiency = (typeof SkillProficiency)[keyof typeof SkillProficiency];

export const SortDirection = {
    Asc: "asc",
    Desc: "desc",
} as const;
export type SortDirection = (typeof SortDirection)[keyof typeof SortDirection];

export const TaskPriority = {
    Low: "low",
    Normal: "normal",
    High: "high",
    Urgent: "urgent",
} as const;
export type TaskPriority = (typeof TaskPriority)[keyof typeof TaskPriority];

export const TaskStatus = {
    Open: "open",
    InProgress: "in_progress",
    Done: "done",
} as const;
export type TaskStatus = (typeof TaskStatus)[keyof typeof TaskStatus];

export const TeamMemberRole = {
    CompanyOwner: "company_owner",
    CompanyAdministrator: "company_administrator",
    Director: "director",
    Analyst: "analyst",
    HrManager: "hr_manager",
    Recruiter: "recruiter",
    HiringManager: "hiring_manager",
    Interviewer: "interviewer",
    Viewer: "viewer",
} as const;
export type TeamMemberRole = (typeof TeamMemberRole)[keyof typeof TeamMemberRole];

export const TranslationDomain = {
    Frontend: "frontend",
    Backend: "backend",
    Shared: "shared",
    Enums: "enums",
    Validation: "validation",
    Emails: "emails",
    Notifications: "notifications",
    Documents: "documents",
    Dictionaries: "dictionaries",
    Seo: "seo",
    Vendor: "vendor",
} as const;
export type TranslationDomain = (typeof TranslationDomain)[keyof typeof TranslationDomain];

export const TranslationExchangeFormat = {
    Csv: "csv",
    Xlsx: "xlsx",
    Xliff: "xliff",
    Zip: "zip",
} as const;
export type TranslationExchangeFormat = (typeof TranslationExchangeFormat)[keyof typeof TranslationExchangeFormat];

export const TranslationProvider = {
    Memory: "memory",
    DeepL: "deepl",
} as const;
export type TranslationProvider = (typeof TranslationProvider)[keyof typeof TranslationProvider];

export const TranslationSource = {
    LanguageFile: "language_file",
    Manual: "manual",
    Imported: "imported",
    MachineTranslation: "machine_translation",
    TranslationMemory: "translation_memory",
} as const;
export type TranslationSource = (typeof TranslationSource)[keyof typeof TranslationSource];

export const TranslationStatus = {
    Missing: "missing",
    Draft: "draft",
    MachineTranslated: "machine_translated",
    NeedsReview: "needs_review",
    Approved: "approved",
    Published: "published",
    Outdated: "outdated",
    Rejected: "rejected",
} as const;
export type TranslationStatus = (typeof TranslationStatus)[keyof typeof TranslationStatus];

export const TranslationTaskItemStatus = {
    Pending: "pending",
    Completed: "completed",
    Skipped: "skipped",
    Failed: "failed",
} as const;
export type TranslationTaskItemStatus = (typeof TranslationTaskItemStatus)[keyof typeof TranslationTaskItemStatus];

export const TranslationTaskSelection = {
    Missing: "missing",
    Outdated: "outdated",
    Selected: "selected",
} as const;
export type TranslationTaskSelection = (typeof TranslationTaskSelection)[keyof typeof TranslationTaskSelection];

export const TranslationTaskStatus = {
    Preview: "preview",
    Ready: "ready",
    Processing: "processing",
    Paused: "paused",
    Completed: "completed",
    Failed: "failed",
} as const;
export type TranslationTaskStatus = (typeof TranslationTaskStatus)[keyof typeof TranslationTaskStatus];

export const TranslationTransition = {
    Review: "review",
    Approve: "approve",
    Reject: "reject",
    Publish: "publish",
    Restore: "restore",
    Reset: "reset",
} as const;
export type TranslationTransition = (typeof TranslationTransition)[keyof typeof TranslationTransition];

export const UserAdminOperation = {
    Block: "block",
    Unblock: "unblock",
    ChangeRole: "role",
    RevokeSessions: "revoke_sessions",
    Notify: "notify",
} as const;
export type UserAdminOperation = (typeof UserAdminOperation)[keyof typeof UserAdminOperation];

export const UserCatalogSort = {
    Id: "id",
    Name: "name",
    Email: "email",
    CreatedAt: "created_at",
    Status: "status",
} as const;
export type UserCatalogSort = (typeof UserCatalogSort)[keyof typeof UserCatalogSort];

export const UserRole = {
    Seeker: "seeker",
    Employer: "employer",
} as const;
export type UserRole = (typeof UserRole)[keyof typeof UserRole];

export const publicEnumChoices = {
    [PublicEnumGroup.CompanySize]: [CompanySize.Solo, CompanySize.Micro, CompanySize.Small, CompanySize.Medium, CompanySize.Large, CompanySize.Enterprise, CompanySize.GlobalEnterprise, CompanySize.UnderTen, CompanySize.TenToFortyNine, CompanySize.FiftyToTwoHundredFortyNine, CompanySize.AtLeastTwoHundredFifty],
    [PublicEnumGroup.JobSearchStatus]: [JobSearchStatus.ActiveSearch, JobSearchStatus.OpenToOffers, JobSearchStatus.TemporarilyUnavailable, JobSearchStatus.NotInterested],
    [PublicEnumGroup.JobSearchSort]: [JobSearchSort.Relevance, JobSearchSort.Latest, JobSearchSort.Oldest, JobSearchSort.SalaryAsc, JobSearchSort.SalaryDesc],
    [PublicEnumGroup.JobWorkMode]: [JobWorkMode.Office, JobWorkMode.Hybrid, JobWorkMode.Remote],
    [PublicEnumGroup.LanguageProficiency]: [LanguageProficiency.A1, LanguageProficiency.A2, LanguageProficiency.B1, LanguageProficiency.B2, LanguageProficiency.C1, LanguageProficiency.C2, LanguageProficiency.Native],
    [PublicEnumGroup.ResumeTemplate]: [ResumeTemplate.Classic, ResumeTemplate.Modern, ResumeTemplate.Compact],
    [PublicEnumGroup.ResumeVisibility]: [ResumeVisibility.Private, ResumeVisibility.ApplicationsOnly, ResumeVisibility.Discoverable],
    [PublicEnumGroup.SalaryPeriod]: [SalaryPeriod.Hourly, SalaryPeriod.Daily, SalaryPeriod.Weekly, SalaryPeriod.Monthly, SalaryPeriod.Yearly],
} as const;

export const ApplicationStatusPipeline = [ApplicationStatus.Pending, ApplicationStatus.Viewed, ApplicationStatus.Reviewed, ApplicationStatus.Shortlisted, ApplicationStatus.Interview, ApplicationStatus.Offer, ApplicationStatus.OfferAccepted, ApplicationStatus.Hired, ApplicationStatus.Rejected, ApplicationStatus.Closed] as const;

export const InterviewStatusUpcoming = [InterviewStatus.Invited, InterviewStatus.Accepted, InterviewStatus.RescheduleRequested] as const;

export const translationTransitions = {
    [TranslationTransition.Review]: { permission: TranslationPermission.Edit, statuses: [TranslationStatus.Draft, TranslationStatus.MachineTranslated] },
    [TranslationTransition.Approve]: { permission: TranslationPermission.Approve, statuses: [TranslationStatus.NeedsReview] },
    [TranslationTransition.Reject]: { permission: TranslationPermission.Review, statuses: [TranslationStatus.NeedsReview, TranslationStatus.Approved] },
    [TranslationTransition.Publish]: { permission: TranslationPermission.Publish, statuses: [TranslationStatus.Approved] },
    [TranslationTransition.Restore]: { permission: TranslationPermission.Restore, statuses: [TranslationStatus.Missing, TranslationStatus.Draft, TranslationStatus.MachineTranslated, TranslationStatus.NeedsReview, TranslationStatus.Approved, TranslationStatus.Published, TranslationStatus.Outdated, TranslationStatus.Rejected] },
    [TranslationTransition.Reset]: { permission: TranslationPermission.Publish, statuses: [TranslationStatus.Missing, TranslationStatus.Draft, TranslationStatus.MachineTranslated, TranslationStatus.NeedsReview, TranslationStatus.Approved, TranslationStatus.Published, TranslationStatus.Outdated, TranslationStatus.Rejected] },
} as const;
