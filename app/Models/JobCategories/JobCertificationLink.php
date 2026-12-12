<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class JobCertificationLink extends Pivot
{
    protected $table = 'job_certifications';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['required' => 'boolean'];
    }
}
