<?php

namespace App\Support\Cabinets;

use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What a report may be filed against: the whitelist behind `reports.reportable_type`.
 * The API accepts the short value (`job`, `company`, `user`); the database stores the model class,
 * so no global morph map is needed (it would also change the stored `tokenable_type` of Sanctum tokens).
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
