<?php

use App\Models\Applications\Application;
use App\Models\Audit\AuditLog;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Messaging\MessageAttachment;
use App\Models\Moderation\Report;
use App\Models\Notifications\ResumeAlert;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeVersion;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Security\SecurityEvent;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Models\Users\User;

// Existing database discriminators are stable even when model namespaces change.
return [
    'App\\Models\\Application' => Application::class,
    'App\\Models\\AuditLog' => AuditLog::class,
    'App\\Models\\Candidate\\Profile' => Profile::class,
    'App\\Models\\Candidate\\ProfileEntry' => ProfileEntry::class,
    'App\\Models\\Candidate\\Resume' => Resume::class,
    'App\\Models\\Candidate\\ResumeGrant' => ResumeGrant::class,
    'App\\Models\\Candidate\\ResumeVersion' => ResumeVersion::class,
    'App\\Models\\Candidate\\SavedSearch' => SavedSearch::class,
    'App\\Models\\Category' => Category::class,
    'App\\Models\\City' => City::class,
    'App\\Models\\Company' => Company::class,
    'App\\Models\\CompanyMember' => CompanyMember::class,
    'App\\Models\\Conversation' => Conversation::class,
    'App\\Models\\Country' => Country::class,
    'App\\Models\\JobFormDetails' => JobFormDetails::class,
    'App\\Models\\JobListing' => JobListing::class,
    'App\\Models\\JobType' => JobType::class,
    'App\\Models\\Message' => Message::class,
    'App\\Models\\MessageAttachment' => MessageAttachment::class,
    'App\\Models\\PlatformSetting' => PlatformSetting::class,
    'App\\Models\\Recruitment\\CompanyProfile' => CompanyProfile::class,
    'App\\Models\\Recruitment\\RecruitmentInterview' => RecruitmentInterview::class,
    'App\\Models\\Recruitment\\RecruitmentOffer' => RecruitmentOffer::class,
    'App\\Models\\Region' => Region::class,
    'App\\Models\\Report' => Report::class,
    'App\\Models\\ResumeAlert' => ResumeAlert::class,
    'App\\Models\\SecurityEvent' => SecurityEvent::class,
    'App\\Models\\Skill' => Skill::class,
    'skill_synonym' => SkillSynonym::class,
    'App\\Models\\User' => User::class,
    'App\\Models\\UserSetting' => UserSetting::class,
];
