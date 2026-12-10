<?php

namespace App\Enums\Notifications;

enum CandidateActivityKind: string
{
    case ApplicationInvite = 'application_invite';
    case ProfileView = 'profile_view';
    case ResumeDownload = 'resume_download';
    case ResumeView = 'resume_view';

    /** @return list<self> */
    public static function resumeAccess(): array
    {
        return [self::ResumeView, self::ResumeDownload];
    }
}
