<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class JobCategoryLink extends Pivot
{
    protected $table = 'job_additional_categories';

    public $timestamps = false;
}
