<?php

use App\Actions\AtsPipeline\TransitionApplicationStage;
use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Actions\Companies\AuthorizeBusinessWrite;
use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\SaveCompanyManagement;
use App\Actions\Companies\UpdateCompany;
use App\Actions\Geography\WriteGeographyAction;
use App\Actions\JobCategories\WriteReference;
use App\Actions\Localization\UpdatePreferredLocale;
use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Companies\CompanyData;
use App\Data\Companies\CompanyRegistrationDetails;
use App\Data\Notifications\NotificationContext;
use App\Enums\Analytics\DashboardPeriod;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Enums\CandidateProfiles\LanguageProficiency;
use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\Geography\LocationKind;
use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Interviews\InterviewType;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\JobOffers\OfferStatus;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobScheduleType;
use App\Enums\Jobs\JobSearchSort;
use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Enums\Localization\TranslationPermission;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Notifications\DigestFrequency;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Reports\RecruitmentReportGroup;
use App\Enums\Resumes\ResumeTemplate;
use App\Enums\Resumes\ResumeVisibility;
use App\Enums\SavedSearches\SavedSearchKind;
use App\Enums\Security\SecurityEventType;
use App\Enums\System\SortDirection;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Events\JobCategories\ProfessionConsolidating;
use App\Filters\CandidateMatching\DirectoryPreferenceFilters;
use App\Filters\CandidateMatching\PreferenceRanking;
use App\Filters\Geography\LocationFilters;
use App\Filters\JobCategories\OccupationSearch;
use App\Filters\Jobs\JobSearchFilters;
use App\Queries\Analytics\DashboardStatistics;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Applications\CandidateApplications;
use App\Queries\AtsPipeline\PipelineQuery;
use App\Queries\Audit\AdminHistory;
use App\Queries\Avatars\VisibleAvatar;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\CandidateProfiles\ProfileEntries;
use App\Queries\Companies\CompanyCatalog;
use App\Queries\ContentManagement\PlatformContent;
use App\Queries\ContentManagement\PublicEditorial;
use App\Queries\Geography\GeographicReferences;
use App\Queries\Geography\SearchLocationsQuery;
use App\Queries\Interviews\InterviewQuery;
use App\Queries\JobCategories\NativeReferences;
use App\Queries\JobCategories\ReferenceEntries;
use App\Queries\JobOffers\RecruitmentOffers;
use App\Queries\Jobs\JobDiscovery;
use App\Queries\Jobs\JobDiscoveryTaxonomy;
use App\Queries\Jobs\JobFilterLabels;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Queries\Messaging\ConversationInbox;
use App\Queries\Notifications\CandidateNotificationFeed;
use App\Queries\Resumes\CandidateResumes;
use App\Queries\Skills\SkillNameFilter;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Queries\Tasks\RecruitmentTasks;
use App\Queries\Verification\CompanyVerificationDocuments;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\CandidateProfiles\ValidLanguageLevel;
use App\Rules\Companies\CompanyJurisdiction;
use App\Rules\Education\EducationEntry;
use App\Rules\Geography\ValidCountryCode;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\JobCategories\OccupationPath;
use App\Rules\Messaging\TabularAttachment;
use App\Rules\Resumes\ResumeFields;
use App\Rules\Resumes\ValidResumeFile;
use App\Rules\Tasks\TaskInput;
use App\Services\Applications\ApplicationDocuments;
use App\Services\Applications\Applications;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\Audit\AuditLogger;
use App\Services\Avatars\AvatarUrls;
use App\Services\Avatars\ProfileAvatarPath;
use App\Services\Avatars\TablerAvatarCatalog;
use App\Services\CandidateMatching\CandidateMatchEvidence;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Services\Certifications\CertificationEntry;
use App\Services\Companies\CompanyMedia;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Favorites\FavoriteJobs;
use App\Services\Geography\CompanyLocation;
use App\Services\Geography\ImportGeographyDataset;
use App\Services\Identity\BrowserSessions;
use App\Services\Integrations\CareerFileStorage;
use App\Services\JobCategories\LpkCode;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\OccupationPaths;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\JobDrafts;
use App\Services\Jobs\Seo\JobSeoEligibility;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\TranslationAccess;
use App\Services\Localization\UiLanguageCatalog;
use App\Services\Messaging\ChatBlocks;
use App\Services\Notifications\CandidateActivity;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Settings\CandidatePrivacy;
use App\Services\Settings\CandidateVisibility;
use App\Services\Skills\ProfileSkills;
use App\Services\SystemHealth\SystemHealth;
use App\Services\Users\AdminUsers;
use App\Support\Audit\MetaSanitizer;
use App\Support\Geography\GeographyNames;
use App\Support\Icons\LucideIconCatalog;
use App\Support\Identity\AccountEmail;
use App\Support\Integrations\WebpImage;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\Jobs\ScreeningQuestions;
use App\Support\Jobs\SearchTerms;
// Export the actual operation or value type and name all approved consuming modules.
use App\Support\Settings\EscoDataset;
use App\Support\Settings\PlatformUiSettings;
use App\Support\Settings\PublicHeaderNavigation;
use App\Support\Settings\ReferenceSearchTerms;
use App\Support\Settings\SystemSeedCatalog;

return [
    AccountEmail::class => ['Users'],
    CompanyMedia::class => ['Media'],
    OccupationSearch::class => ['Candidates', 'Jobs'],
    JobDiscoveryTaxonomy::class => ['Seo'],
    LpkCode::class => ['Jobs'],
    LpkDataset::class => ['Jobs', 'Seo'],
    SystemSeedCatalog::class => ['JobCategories'],
    EscoDataset::class => ['JobCategories'],
    ReferenceSearchTerms::class => ['JobCategories'],
    LucideIconCatalog::class => ['Settings', 'Companies', 'Localization', 'ContentManagement'],
    PlatformUiSettings::class => ['ContentManagement'],
    PublicHeaderNavigation::class => ['ContentManagement'],
    CandidateActivityKind::class => ['Analytics', 'Applications', 'Candidates', 'Resumes'],
    RecruitmentReportGroup::class => ['Analytics'],
    JobWorkMode::class => ['Companies', 'Localization', 'Seo'],
    JobSearchSort::class => ['Localization'],
    DashboardPeriod::class => ['Administration', 'SystemHealth'],
    SortDirection::class => ['Companies', 'Jobs', 'Users'],
    ResumeVisibility::class => ['Localization'],
    ResumeTemplate::class => ['Localization'],
    ModerationStatus::class => ['Jobs'],
    SalaryPeriod::class => ['Companies', 'Candidates', 'Localization', 'Seo'],
    SalaryTaxType::class => ['Companies', 'Seo'],
    JobPriority::class => ['Recruitment'],
    ApplicationDeadline::class => ['Media'],
    OfferStatus::class => ['Media'],
    InterviewStatus::class => ['Jobs', 'Media'],
    UserRole::class => ['Users'],
    CompanyVerificationStatus::class => ['Analytics'],
    LanguageProficiency::class => ['Candidates', 'Jobs', 'Localization'],
    JobSearchStatus::class => ['Localization'],
    UpdatePreferredLocale::class => ['CandidateProfiles'],
    CompanyCatalog::class => ['Jobs', 'Seo'],
    PublicEditorial::class => ['Seo'],
    JobDiscoveryKind::class => ['Seo', 'ContentManagement'],
    ReferenceKind::class => ['Candidates', 'Jobs', 'Seo'],
    JobLifecycle::class => ['Analytics'],
    JobStatus::class => ['Seo'],
    ProfileEntryType::class => ['Candidates'],
    JobDraftStatus::class => ['JobCategories'],
    ProfessionConsolidating::class => ['CandidateProfiles'],
    SavedSearchKind::class => ['JobCategories', 'Candidates'],
    ProfileEntries::class => ['Candidates'],
    OccupationLinkKind::class => ['Candidates', 'Jobs'],
    JobQuery::class => ['Seo'],
    PublicJobDiscovery::class => ['Seo'],
    JobSearchFilters::class => ['Seo'],
    JobSeoEligibility::class => ['Seo'],
    ValidCountryCode::class => ['Jobs'],
    ApplicationQuery::class => ['Analytics', 'AtsPipeline', 'JobOffers'],
    ApplicationStatus::class => ['Analytics', 'AtsPipeline', 'JobOffers', 'Jobs', 'Recruitment'],
    CandidateApplications::class => ['Candidates', 'Users'],
    InterviewQuery::class => ['Analytics', 'Applications', 'AtsPipeline'],
    Applications::class => ['JobOffers', 'Messaging'],
    ApplicationDocuments::class => ['AtsPipeline'],
    RecruitmentOffers::class => ['Candidates', 'Users'],
    PipelineQuery::class => ['JobOffers'],
    CompanySize::class => ['Localization'],
    DigestFrequency::class => ['Candidates'],
    NotificationPreferences::class => ['Candidates'],
    CandidateNotificationFeed::class => ['Candidates'],
    CandidateResumes::class => ['Candidates', 'Users'],
    ConversationInbox::class => ['Analytics', 'Candidates'],
    RecruitmentTasks::class => ['Analytics'],
    JobDrafts::class => ['Analytics'],
    DashboardStatistics::class => ['Administration'],
    RecruitmentStage::class => ['JobOffers'],
    TransitionApplicationStage::class => ['JobOffers'],
    AdminHistory::class => ['Candidates', 'Companies', 'Jobs', 'Moderation', 'Users'],
    AuditLogger::class => ['Applications', 'Candidates', 'Companies', 'ContentManagement', 'Geography', 'JobCategories', 'Jobs', 'Localization', 'Moderation', 'Settings', 'Skills', 'TranslationManagement', 'Users', 'Verification'],
    MetaSanitizer::class => ['Security'],
    PreferenceRanking::class => ['Jobs'],
    DirectoryPreferenceFilters::class => ['Candidates'],
    CandidateMatchEvidence::class => ['Candidates'],
    SkillNameFilter::class => ['Candidates', 'Jobs'],
    CareerProfile::class => ['Candidates', 'Identity'],
    VisibleAvatar::class => ['Applications', 'Interviews', 'JobOffers', 'Recruitment', 'TalentPools'],
    ProfileAvatarPath::class => ['CandidateProfiles'],
    TablerAvatarCatalog::class => ['Media'],
    AvatarUrls::class => ['AtsPipeline', 'Messaging', 'Recruitment', 'TalentPools', 'Tasks'],
    CandidateVisibility::class => ['Applications', 'AtsPipeline', 'Avatars', 'CandidateProfiles', 'Candidates', 'Messaging', 'Moderation', 'Resumes', 'TalentPools'],
    ChatBlocks::class => ['Candidates'],
    ProfileAssets::class => ['Messaging'],
    CreateCandidateProfile::class => ['Identity', 'Users'],
    SaveCompanyManagement::class => ['Recruitment'],
    CompanyStatus::class => ['Jobs'],
    InterviewFormat::class => ['Companies'],
    InterviewType::class => ['Companies'],
    ApplicationMethod::class => ['Companies'],
    JobScheduleType::class => ['Companies'],
    AuthorizeBusinessWrite::class => ['Jobs'],
    CreateCompany::class => ['Identity', 'Jobs'],
    UpdateCompany::class => ['Jobs'],
    CompanyData::class => ['Identity', 'Jobs'],
    CompanyRegistrationDetails::class => ['Identity'],
    CompanyVerificationDocuments::class => ['Identity'],
    WorkPreferences::class => ['CandidateMatching', 'Identity'],
    ValidLanguageLevel::class => ['Candidates'],
    CertificationEntry::class => ['CandidateProfiles'],
    CompanyAccess::class => ['Media', 'Companies', 'Analytics', 'Applications', 'AtsPipeline', 'Avatars', 'Candidates', 'Identity', 'Interviews', 'JobOffers', 'Jobs', 'Messaging', 'Moderation', 'Recruitment', 'Settings', 'TalentPools', 'Tasks'],
    CompanyLocation::class => ['Companies', 'Recruitment'],
    CompanyJurisdiction::class => ['Recruitment'],
    RichTextDocument::class => ['Applications', 'Companies', 'Interviews', 'JobOffers', 'Jobs', 'Recruitment', 'Resumes', 'TalentPools', 'Tasks'],
    EducationEntry::class => ['CandidateProfiles'],
    FavoriteJobs::class => ['Candidates'],
    GeographicReferences::class => ['JobCategories', 'Jobs', 'TranslationManagement'],
    LocationKind::class => ['CandidateProfiles'],
    GeographyNames::class => ['JobCategories', 'Jobs'],
    ImportGeographyDataset::class => ['Settings'],
    LocationFilters::class => ['Analytics', 'Candidates', 'Jobs', 'Seo'],
    SearchLocationsQuery::class => ['CandidateProfiles', 'Jobs', 'Seo'],
    ValidLocationHierarchy::class => ['Companies', 'CandidateProfiles', 'Jobs'],
    WebpImage::class => ['Avatars', 'Companies', 'Media'],
    CareerFileStorage::class => ['CandidateProfiles', 'Certifications', 'Media'],
    NativeReferences::class => ['CandidateProfiles', 'Candidates', 'Jobs'],
    ProfileTaxonomy::class => ['Users'],
    OccupationPath::class => ['Users', 'CandidateProfiles', 'Candidates', 'Jobs', 'Resumes', 'Seo'],
    OccupationPaths::class => ['Jobs'],
    OccupationIndex::class => ['Companies', 'Jobs', 'Candidates'],
    ReferenceCatalog::class => ['Candidates', 'CandidateMatching', 'Resumes', 'Companies', 'Administration', 'AtsPipeline', 'CandidateProfiles', 'Jobs', 'JobOffers', 'Seo', 'TranslationManagement'],
    ReferenceEntries::class => ['TranslationManagement'],
    WriteReference::class => ['TranslationManagement'],
    WriteGeographyAction::class => ['TranslationManagement'],
    ManagedLanguage::class => ['Settings', 'Applications', 'Candidates', 'Companies', 'ContentManagement', 'Identity', 'JobCategories', 'JobOffers', 'Jobs', 'Messaging', 'Resumes', 'Seo', 'TranslationManagement'],
    PlatformContent::class => ['Identity', 'Seo'],
    JobDiscovery::class => ['Candidates'],
    JobFilterLabels::class => ['Candidates'],
    ScreeningQuestions::class => ['Applications'],
    SearchTerms::class => ['Candidates'],
    CandidateActivity::class => ['Applications', 'Candidates', 'Resumes'],
    SendCabinetNotification::class => ['Candidates', 'Interviews', 'JobOffers', 'Messaging', 'Users'],
    NotificationContext::class => ['Candidates', 'Interviews', 'JobOffers', 'Messaging', 'Users'],
    NotificationCategory::class => ['Candidates', 'Interviews', 'JobOffers', 'Messaging', 'Users'],
    RecruitmentActivity::class => ['AtsPipeline', 'Companies', 'CompanyTeams', 'Interviews', 'JobOffers', 'Jobs', 'Recruitment', 'Tasks'],
    RecruitmentScope::class => ['Media', 'Analytics', 'Applications', 'AtsPipeline', 'Candidates', 'Interviews', 'JobOffers', 'TalentPools', 'Tasks'],
    ResumeFields::class => ['CandidateProfiles', 'Education'],
    TabularAttachment::class => ['Media'],
    TalentPoolQuery::class => ['Media'],
    TaskInput::class => ['Media'],
    ValidResumeFile::class => ['Messaging', 'Media'],
    SavedJobSearches::class => ['Candidates', 'Jobs'],
    SecurityEventRecorder::class => ['Identity', 'Users'],
    SecurityEventType::class => ['Identity', 'Users'],
    BrowserSessions::class => ['Users'],
    AdminLevel::class => ['Localization', 'Users'],
    EnumTranslationRegistry::class => ['Companies', 'TranslationManagement'],
    TranslationAccess::class => ['TranslationManagement'],
    TranslationPermission::class => ['ContentManagement', 'TranslationManagement'],
    TranslationStatus::class => ['ContentManagement'],
    TranslationTransition::class => ['ContentManagement'],
    UiLanguageCatalog::class => ['TranslationManagement'],
    Cabinet::class => ['Avatars', 'Candidates', 'Users'],
    CandidatePrivacy::class => ['CandidateProfiles', 'Candidates', 'Jobs', 'Users'],
    ProfileSkills::class => ['CandidateProfiles'],
    SystemHealth::class => ['Administration'],
    AdminUsers::class => ['Candidates'],
];
