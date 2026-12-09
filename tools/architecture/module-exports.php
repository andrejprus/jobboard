<?php

use App\Actions\AtsPipeline\TransitionApplicationStage;
use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Companies\CompanyData;
use App\Data\Companies\CompanyRegistrationDetails;
use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Security\SecurityEventType;
use App\Filters\CandidateMatching\DirectoryPreferenceFilters;
use App\Filters\CandidateMatching\PreferenceRanking;
use App\Filters\Geography\LocationFilters;
use App\Queries\Analytics\DashboardStatistics;
use App\Queries\Applications\ApplicationQuery;
use App\Queries\Applications\CandidateApplications;
use App\Queries\Audit\AdminHistory;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\Geography\GeographicReferences;
use App\Queries\Geography\SearchLocationsQuery;
use App\Queries\JobCategories\NativeReferences;
use App\Queries\Jobs\JobDiscovery;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\Education\EducationEntry;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\Resumes\ResumeFields;
use App\Services\Applications\Applications;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\Audit\AuditLogger;
use App\Services\CandidateMatching\CandidateMatchEvidence;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Services\Certifications\CertificationEntry;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Favorites\FavoriteJobs;
use App\Services\Geography\CompanyLocation;
use App\Services\Identity\BrowserSessions;
use App\Services\Integrations\CareerFileStorage;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Notifications\CandidateActivity;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\SavedSearches\SavedJobSearches;
use App\Services\Security\SecurityEventRecorder;
use App\Services\Settings\CandidatePrivacy;
use App\Services\Skills\ProfileSkills;
use App\Services\SystemHealth\SystemHealth;
use App\Services\Users\AdminUsers;
use App\Support\Audit\MetaSanitizer;
use App\Support\Geography\GeographyNames;
use App\Support\Jobs\ScreeningQuestions;

// Export the actual operation or value type and name all approved consuming modules.
return [
    ApplicationQuery::class => ['Analytics', 'AtsPipeline', 'JobOffers'],
    CandidateApplications::class => ['Candidates', 'Users'],
    Applications::class => ['JobOffers', 'Messaging'],
    DashboardStatistics::class => ['Administration'],
    RecruitmentStage::class => ['JobOffers'],
    TransitionApplicationStage::class => ['JobOffers'],
    AdminHistory::class => ['Candidates', 'Companies', 'Jobs', 'Moderation', 'Users'],
    AuditLogger::class => ['Applications', 'Candidates', 'Companies', 'ContentManagement', 'Geography', 'JobCategories', 'Jobs', 'Localization', 'Moderation', 'Settings', 'Skills', 'Users', 'Verification'],
    MetaSanitizer::class => ['Security'],
    PreferenceRanking::class => ['Jobs'],
    DirectoryPreferenceFilters::class => ['Candidates'],
    CandidateMatchEvidence::class => ['Candidates'],
    CareerProfile::class => ['Candidates'],
    CandidateVisibility::class => ['Applications', 'Candidates', 'Messaging', 'Moderation', 'TalentPools'],
    ProfileAssets::class => ['Messaging'],
    ProfileSchema::class => ['Settings'],
    CreateCandidateProfile::class => ['Identity'],
    CreateCompany::class => ['Identity', 'Jobs'],
    UpdateCompany::class => ['Jobs'],
    CompanyData::class => ['Identity', 'Jobs'],
    CompanyRegistrationDetails::class => ['Identity'],
    WorkPreferences::class => ['CandidateMatching'],
    CertificationEntry::class => ['CandidateProfiles'],
    CompanyAccess::class => ['Analytics', 'Applications', 'AtsPipeline', 'Candidates', 'Interviews', 'JobOffers', 'Jobs', 'Messaging', 'Moderation', 'Recruitment', 'TalentPools', 'Tasks'],
    CompanyLocation::class => ['Recruitment'],
    RichTextDocument::class => ['Companies', 'JobOffers', 'Jobs', 'Resumes'],
    EducationEntry::class => ['CandidateProfiles'],
    FavoriteJobs::class => ['Candidates', 'Jobs'],
    GeographicReferences::class => ['CandidateMatching', 'CandidateProfiles', 'JobCategories', 'Jobs'],
    GeographyNames::class => ['Jobs'],
    LocationFilters::class => ['Analytics', 'Candidates', 'Jobs'],
    SearchLocationsQuery::class => ['CandidateProfiles', 'Jobs'],
    ValidLocationHierarchy::class => ['CandidateProfiles', 'Jobs'],
    CareerFileStorage::class => ['CandidateProfiles', 'Certifications'],
    NativeReferences::class => ['Jobs', 'Skills'],
    ReferenceCatalog::class => ['Administration', 'Jobs'],
    JobDiscovery::class => ['Candidates'],
    ScreeningQuestions::class => ['Applications'],
    CandidateActivity::class => ['Applications', 'Candidates', 'Resumes'],
    SendCabinetNotification::class => ['Candidates', 'JobOffers', 'Users'],
    RecruitmentActivity::class => ['AtsPipeline', 'CompanyTeams', 'Interviews', 'JobOffers', 'Recruitment', 'Tasks'],
    RecruitmentScope::class => ['Analytics', 'Applications', 'AtsPipeline', 'Interviews', 'JobOffers', 'TalentPools', 'Tasks'],
    ResumeFields::class => ['CandidateProfiles', 'Education'],
    ValidResumeFile::class => ['Messaging'],
    SavedJobSearches::class => ['Candidates', 'Jobs'],
    SecurityEventRecorder::class => ['Identity', 'Users'],
    SecurityEventType::class => ['Identity', 'Users'],
    BrowserSessions::class => ['Users'],
    AdminLevel::class => ['Users'],
    Cabinet::class => ['Users'],
    CandidatePrivacy::class => ['Candidates', 'Jobs', 'Users'],
    ProfileSkills::class => ['CandidateProfiles'],
    SystemHealth::class => ['Administration'],
    AdminUsers::class => ['Candidates'],
];
