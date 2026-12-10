<?php

namespace App\Enums\Jobs;

/** Status of an editor draft or the read-only projection used before a draft is opened. */
enum JobDraftStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Editing = 'editing';
}
