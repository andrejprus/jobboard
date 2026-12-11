<?php

namespace App\Enums;

use Illuminate\Support\Facades\Route;

/** A functional owner can expose operations through several API audiences. */
enum BusinessModule: string
{
    case Identity = 'identity';
    case Users = 'users';
    case Avatars = 'avatars';
    case Media = 'media';
    case Icons = 'icons';
    case Administration = 'administration';
    case Candidates = 'candidates';
    case CandidateProfiles = 'candidate-profiles';
    case Companies = 'companies';
    case CompanyTeams = 'company-teams';
    case Jobs = 'jobs';
    case JobCategories = 'job-categories';
    case Skills = 'skills';
    case Education = 'education';
    case Certifications = 'certifications';
    case Resumes = 'resumes';
    case Applications = 'applications';
    case Recruitment = 'recruitment';
    case AtsPipeline = 'ats-pipeline';
    case CandidateMatching = 'candidate-matching';
    case TalentPools = 'talent-pools';
    case Interviews = 'interviews';
    case JobOffers = 'job-offers';
    case Tasks = 'tasks';
    case Messaging = 'messaging';
    case Notifications = 'notifications';
    case SavedSearches = 'saved-searches';
    case Favorites = 'favorites';
    case Analytics = 'analytics';
    case Reports = 'reports';
    case Moderation = 'moderation';
    case Verification = 'verification';
    case Localization = 'localization';
    case TranslationManagement = 'translation-management';
    case Settings = 'settings';
    case Security = 'security';
    case Audit = 'audit';
    case Integrations = 'integrations';
    case SystemHealth = 'system-health';
    case System = 'system';
    case ContentManagement = 'content-management';
    case Geography = 'geography';
    case Seo = 'seo';

    public function mount(string $surface): void
    {
        Route::group(['business_module' => $this->value], base_path("routes/api/v1/modules/{$this->value}/{$surface}.php"));
    }
}
