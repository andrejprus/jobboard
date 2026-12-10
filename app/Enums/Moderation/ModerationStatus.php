<?php

namespace App\Enums\Moderation;

/**
 * `job_listings.moderation_status`: only approved jobs are public; hidden jobs stay visible to their owner.
 */
enum ModerationStatus: string
{
    case Approved = 'approved';
    case Hidden = 'hidden';
    case Rejected = 'rejected';
    case CorrectionsRequested = 'corrections_requested';
}
