<?php

namespace App\Queries\Settings\Sections;

use App\Models\Settings\JobDetailSection;
use App\Support\Settings\Sections\JobDetailSectionLayout;

final class ReadJobDetailSections
{
    public function handle(): JobDetailSectionLayout
    {
        return JobDetailSection::query()->find(JobDetailSection::PAGE)?->layout() ?? JobDetailSectionLayout::resolve();
    }
}
