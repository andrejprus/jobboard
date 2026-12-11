<?php

namespace App\Models\CompanyTeams;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class CompanyMemberJob extends Pivot
{
    protected $table = 'company_member_jobs';

    public $timestamps = false;
}
