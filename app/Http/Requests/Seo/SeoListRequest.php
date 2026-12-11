<?php

namespace App\Http\Requests\Seo;

use App\Http\Requests\Support\PageRequest;
use App\Models\Seo\SeoAuditResult;
use App\Rules\Fields;
use Illuminate\Validation\Rule;

final class SeoListRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q' => Fields::text(120)->nullable(),
            'locale' => Fields::text(42)->nullable()->rule('regex:'.Fields::LOCALE_PATTERN),
            'section' => Fields::text(32)->sometimes()->rule(Rule::in(['settings', 'templates', 'metadata', 'landings', 'redirects'])),
            'check' => Fields::text(32)->sometimes()->rule(Rule::in(SeoAuditResult::CHECKS)),
        ];
    }
}
