<?php

namespace App\Support\Cabinets;

/**
 * `job_listings.moderation_status`: only approved jobs are public; hidden jobs stay visible to their owner.
 */
enum ModerationStatus: string
{
    case Approved = 'approved';
    case Hidden = 'hidden';
}
