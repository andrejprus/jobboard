<?php

namespace App\Enums\Resumes;

enum ResumeTemplate: string
{
    case Classic = 'classic';
    case Modern = 'modern';
    case Compact = 'compact';
}
