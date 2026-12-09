<?php

namespace App\Enums\Moderation;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a report may be filed against: the whitelist behind `reports.reportable_type`.
 * The API accepts short values. Eloquent resolves the stored types through the model type map.
 */
enum ReportTarget: string
{
    case Job = 'job';
    case Company = 'company';
    case User = 'user';

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Job => JobListing::class,
            self::Company => Company::class,
            self::User => User::class,
        };
    }
}
