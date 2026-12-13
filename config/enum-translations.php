<?php

use App\Enums\Analytics\DashboardPeriod;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Applications\ApplicationSubmissionFailure;
use App\Enums\Applications\CandidateApplicationGroup;
use App\Enums\Applications\CandidateApplicationStatus;
use App\Enums\BusinessModule;
use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Enums\CandidateProfiles\RemoteWorkPreference;
use App\Enums\Candidates\CandidateAdminStatus;
use App\Enums\Candidates\CandidateSearchMode;
use App\Enums\Candidates\SkillProficiency;
use App\Enums\Companies\CompanyCatalogSort;
use App\Enums\Companies\CompanyContactKind;
use App\Enums\Companies\CompanyContactMethod;
use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyLanguageUsage;
use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyType;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Companies\HiringStageDurationUnit;
use App\Enums\Companies\SalaryPaymentFrequency;
use App\Enums\Companies\SalaryReviewFrequency;
use App\Enums\Companies\SalaryTransparency;
use App\Enums\CompanyTeams\CompanyInvitationStatus;
use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\ContentManagement\ContactMessageCategory;
use App\Enums\ContentManagement\ContactMessageStatus;
use App\Enums\Geography\LocationKind;
use App\Enums\Geography\LocationSort;
use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\AuthenticationAttempt;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\DeviceTokenAbility;
use App\Enums\Identity\OnboardingOperation;
use App\Enums\Identity\OnboardingStep;
use App\Enums\Identity\OnboardingStepState;
use App\Enums\Identity\UserRole;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewResponse;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Interviews\InterviewType;
use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\JobOffers\OfferAction;
use App\Enums\JobOffers\OfferResponse;
use App\Enums\JobOffers\OfferStatus;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobAdminSort;
use App\Enums\Jobs\JobCommand;
use App\Enums\Jobs\JobContactVisibility;
use App\Enums\Jobs\JobDateFilter;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobFormIntent;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobManagementSort;
use App\Enums\Jobs\JobModerationDecision;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\MatchingSalaryPeriod;
use App\Enums\Jobs\PartnerFeed;
use App\Enums\Jobs\ProbationPeriodUnit;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Enums\Jobs\ScreeningQuestionType;
use App\Enums\Localization\LocaleDirection;
use App\Enums\Localization\PublicEnumGroup;
use App\Enums\Localization\TranslationPermission;
use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\Moderation\ReportPriority;
use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use App\Enums\Moderation\ReportTarget;
use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Notifications\DigestFrequency;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Notifications\RecruitmentNotificationSource;
use App\Enums\Recruitment\ScorecardRating;
use App\Enums\Reports\ExportFormat;
use App\Enums\Reports\RecruitmentMetric;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Enums\Resumes\ResumeFormat;
use App\Enums\Resumes\ResumeTemplate;
use App\Enums\Resumes\ResumeVisibility;
use App\Enums\SavedSearches\SavedSearchKind;
use App\Enums\Security\SecurityEventType;
use App\Enums\Seo\IndexingStatus;
use App\Enums\Seo\IndexingType;
use App\Enums\Seo\SearchConsoleReport;
use App\Enums\Seo\SeoRedirectStatus;
use App\Enums\Seo\SeoSection;
use App\Enums\Seo\SeoTemplateType;
use App\Enums\Settings\ProfileAudience;
use App\Enums\System\SortDirection;
use App\Enums\Tasks\TaskPriority;
use App\Enums\Tasks\TaskStatus;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskSelection;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Enums\Users\AccountStatus;
use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
use App\Enums\Users\UserAdminOperation;
use App\Enums\Users\UserCatalogSort;

return [
    'groups' => [
        'account_status' => AccountStatus::class,
        'admin_level' => AdminLevel::class,
        'application_method' => ApplicationMethod::class,
        'application_status' => ApplicationStatus::class,
        'cabinet' => Cabinet::class,
        'candidate_activity_kind' => CandidateActivityKind::class,
        'candidate_admin_status' => CandidateAdminStatus::class,
        'candidate_application_status' => CandidateApplicationStatus::class,
        'candidate_search_mode' => CandidateSearchMode::class,
        'company_contact_kind' => CompanyContactKind::class,
        'company_contact_method' => CompanyContactMethod::class,
        'company_language_usage' => CompanyLanguageUsage::class,
        'company_location_type' => CompanyLocationType::class,
        'company_profile_visibility' => CompanyProfileVisibility::class,
        'company_status' => CompanyStatus::class,
        'company_type' => CompanyType::class,
        'hiring_stage_duration_unit' => HiringStageDurationUnit::class,
        'salary_payment_frequency' => SalaryPaymentFrequency::class,
        'salary_review_frequency' => SalaryReviewFrequency::class,
        'salary_transparency' => SalaryTransparency::class,
        'company_catalog_sort' => CompanyCatalogSort::class,
        'company_document_type' => CompanyDocumentType::class,
        'company_document_visibility' => CompanyDocumentVisibility::class,
        'company_invitation_status' => CompanyInvitationStatus::class,
        'company_media_type' => CompanyMediaType::class,
        'company_membership_status' => CompanyMembershipStatus::class,
        'company_permission' => CompanyPermission::class,
        'company_review_action' => CompanyReviewAction::class,
        'company_size' => CompanySize::class,
        'company_verification_status' => CompanyVerificationStatus::class,
        'contact_message_category' => ContactMessageCategory::class,
        'contact_message_status' => ContactMessageStatus::class,
        'dashboard_period' => DashboardPeriod::class,
        'digest_frequency' => DigestFrequency::class,
        'export_format' => ExportFormat::class,
        'interview_format' => InterviewFormat::class,
        'interview_response' => InterviewResponse::class,
        'interview_status' => InterviewStatus::class,
        'interview_type' => InterviewType::class,
        'job_admin_sort' => JobAdminSort::class,
        'job_command' => JobCommand::class,
        'job_contact_visibility' => JobContactVisibility::class,
        'job_date_filter' => JobDateFilter::class,
        'job_draft_status' => JobDraftStatus::class,
        'job_form_intent' => JobFormIntent::class,
        'job_lifecycle' => JobLifecycle::class,
        'job_management_sort' => JobManagementSort::class,
        'job_moderation_decision' => JobModerationDecision::class,
        'job_priority' => JobPriority::class,
        'job_schedule_type' => JobScheduleType::class,
        'job_search_sort' => JobSearchSort::class,
        'job_search_status' => JobSearchStatus::class,
        'job_status' => JobStatus::class,
        'language_proficiency' => LanguageProficiency::class,
        'location_kind' => LocationKind::class,
        'locale_direction' => LocaleDirection::class,
        'location_sort' => LocationSort::class,
        'moderation_status' => ModerationStatus::class,
        'notification_category' => NotificationCategory::class,
        'document_subject' => DocumentSubject::class,
        'document_purpose' => DocumentPurpose::class,
        'occupation_alias_kind' => OccupationAliasKind::class,
        'offer_action' => OfferAction::class,
        'offer_response' => OfferResponse::class,
        'offer_status' => OfferStatus::class,
        'privacy_request_kind' => PrivacyRequestKind::class,
        'privacy_request_status' => PrivacyRequestStatus::class,
        'probation_period_unit' => ProbationPeriodUnit::class,
        'profession_suggestion_status' => ProfessionSuggestionStatus::class,
        'profile_audience' => ProfileAudience::class,
        'profile_entry_type' => ProfileEntryType::class,
        'recruitment_metric' => RecruitmentMetric::class,
        'recruitment_report_group' => RecruitmentReportGroup::class,
        'remote_work_preference' => RemoteWorkPreference::class,
        'report_priority' => ReportPriority::class,
        'report_reason' => ReportReason::class,
        'report_status' => ReportStatus::class,
        'report_target' => ReportTarget::class,
        'application_submission_failure' => ApplicationSubmissionFailure::class,
        'search_console_report' => SearchConsoleReport::class,
        'seo_section' => SeoSection::class,
        'seo_template_type' => SeoTemplateType::class,
        'seo_redirect_status' => SeoRedirectStatus::class,
        'resume_format' => ResumeFormat::class,
        'resume_template' => ResumeTemplate::class,
        'resume_visibility' => ResumeVisibility::class,
        'salary_period' => SalaryPeriod::class,
        'salary_tax_type' => SalaryTaxType::class,
        'scorecard_rating' => ScorecardRating::class,
        'screening_question_type' => ScreeningQuestionType::class,
        'security_event_type' => SecurityEventType::class,
        'seo_indexing_status' => IndexingStatus::class,
        'seo_indexing_type' => IndexingType::class,
        'skill_proficiency' => SkillProficiency::class,
        'sort_direction' => SortDirection::class,
        'task_priority' => TaskPriority::class,
        'task_status' => TaskStatus::class,
        'team_member_role' => TeamMemberRole::class,
        'dictionary_translation_field' => DictionaryTranslationField::class,
        'translation_domain' => TranslationDomain::class,
        'translation_exchange_format' => TranslationExchangeFormat::class,
        'translation_permission' => TranslationPermission::class,
        'translation_provider' => TranslationProvider::class,
        'translation_source' => TranslationSource::class,
        'translation_status' => TranslationStatus::class,
        'translation_task_selection' => TranslationTaskSelection::class,
        'translation_task_status' => TranslationTaskStatus::class,
        'translation_transition' => TranslationTransition::class,
        'user_admin_operation' => UserAdminOperation::class,
        'user_catalog_sort' => UserCatalogSort::class,
        'user_role' => UserRole::class,
        'work_mode' => JobWorkMode::class,
    ],
    'technical' => [
        PartnerFeed::class => 'partner_feed',
        SavedSearchKind::class => 'saved_search_kind',
        CandidateApplicationGroup::class => 'candidate_application_group',
        OnboardingOperation::class => 'onboarding_protocol',
        OnboardingStep::class => 'onboarding_protocol',
        OnboardingStepState::class => 'onboarding_protocol',
        JobDiscoveryKind::class => 'job_discovery_kind',
        BusinessModule::class => 'business_module',
        ReferenceKind::class => 'reference_kind',
        OccupationLinkKind::class => 'occupation_link_kind',
        RecruitmentNotificationSource::class => 'recruitment_notification_source',
        AuthenticationAttempt::class => 'authentication_attempt',
        DeviceTokenAbility::class => 'device_token_ability',
        MatchingSalaryPeriod::class => 'matching_salary_period',
        PublicEnumGroup::class => 'public_enum_group',
        TranslationTaskItemStatus::class => 'translation_task_item_status',
    ],
    'descriptions' => [
        TranslationStatus::class => [TranslationStatus::MachineTranslated->value, TranslationStatus::Approved->value, TranslationStatus::Outdated->value],
    ],
    'presentation' => [
        AccountStatus::class => [
            AccountStatus::Active->value => ['success', 'success'],
            AccountStatus::Blocked->value => ['danger', 'blocked'],
        ],
        InterviewStatus::class => [
            InterviewStatus::Invited->value => ['info', 'calendar'],
            InterviewStatus::Accepted->value => ['success', 'success'],
            InterviewStatus::Declined->value => ['danger', 'reject'],
            InterviewStatus::RescheduleRequested->value => ['warning', 'calendar'],
            InterviewStatus::Cancelled->value => ['neutral', 'close'],
            InterviewStatus::Completed->value => ['success', 'confirm'],
        ],
        NotificationCategory::class => [
            NotificationCategory::Applications->value => ['neutral', 'documents'],
            NotificationCategory::Jobs->value => ['neutral', 'jobs'],
            NotificationCategory::Messages->value => ['neutral', 'messages'],
            NotificationCategory::Interviews->value => ['neutral', 'interview'],
            NotificationCategory::Recommendations->value => ['neutral', 'favorites'],
            NotificationCategory::SavedSearches->value => ['neutral', 'search'],
            NotificationCategory::Security->value => ['neutral', 'security'],
            NotificationCategory::System->value => ['neutral', 'info'],
        ],
        InterviewType::class => [
            InterviewType::Online->value => ['neutral', 'remote'],
            InterviewType::Phone->value => ['neutral', 'phone'],
            InterviewType::Onsite->value => ['neutral', 'location'],
        ],
        JobLifecycle::class => [
            JobLifecycle::Active->value => ['success', 'success'],
            JobLifecycle::Draft->value => ['neutral', 'draft'],
            JobLifecycle::Paused->value => ['warning', 'pause'],
            JobLifecycle::Closed->value => ['neutral', 'archive'],
            JobLifecycle::Archived->value => ['neutral', 'archive'],
            JobLifecycle::Expired->value => ['warning', 'time'],
        ],
        CompanyVerificationStatus::class => [
            CompanyVerificationStatus::Verified->value => ['success', 'verification'],
            CompanyVerificationStatus::Pending->value => ['warning', 'time'],
            CompanyVerificationStatus::DocumentsRequested->value => ['warning', 'documents'],
            CompanyVerificationStatus::Rejected->value => ['danger', 'reject'],
        ],
        TranslationStatus::class => [
            TranslationStatus::Missing->value => ['warning', 'warning'],
            TranslationStatus::Draft->value => ['neutral', 'draft'],
            TranslationStatus::MachineTranslated->value => ['info', 'languages'],
            TranslationStatus::NeedsReview->value => ['warning', 'review'],
            TranslationStatus::Approved->value => ['success', 'success'],
            TranslationStatus::Published->value => ['success', 'website'],
            TranslationStatus::Outdated->value => ['warning', 'warning'],
            TranslationStatus::Rejected->value => ['danger', 'reject'],
        ],
        CandidateApplicationStatus::class => [
            CandidateApplicationStatus::Submitted->value => ['info', 'send'],
            CandidateApplicationStatus::Reviewing->value => ['info', 'review'],
            CandidateApplicationStatus::Shortlisted->value => ['info', 'tasks'],
            CandidateApplicationStatus::Interview->value => ['info', 'interview'],
            CandidateApplicationStatus::Offer->value => ['info', 'offer'],
            CandidateApplicationStatus::Hired->value => ['success', 'success'],
            CandidateApplicationStatus::Rejected->value => ['danger', 'reject'],
            CandidateApplicationStatus::Withdrawn->value => ['neutral', 'archive'],
            CandidateApplicationStatus::Closed->value => ['neutral', 'archive'],
        ],
    ],
];
