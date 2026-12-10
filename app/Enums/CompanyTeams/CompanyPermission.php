<?php

namespace App\Enums\CompanyTeams;

enum CompanyPermission: string
{
    case JobsView = 'jobs.view';
    case JobsManage = 'jobs.manage';
    case ApplicationsView = 'applications.view';
    case ApplicationsManage = 'applications.manage';
    case CandidatesSearch = 'candidates.search';
    case CompanyManage = 'company.manage';
    case TeamManage = 'team.manage';
    case AnalyticsView = 'analytics.view';
    case InterviewsManage = 'interviews.manage';
    case NotesView = 'notes.view';
    case ScorecardsWrite = 'scorecards.write';
    case TasksManage = 'tasks.manage';
    case TalentManage = 'talent.manage';
    case StagesManage = 'stages.manage';
    case OffersView = 'offers.view';
    case OffersManage = 'offers.manage';
    case OffersApprove = 'offers.approve';
}
