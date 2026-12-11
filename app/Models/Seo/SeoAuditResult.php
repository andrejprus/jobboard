<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoAuditResult extends Model
{
    public const CHECKS = [
        'http', 'missing_title', 'missing_description', 'duplicate_metadata', 'html', 'canonical', 'open_graph',
        'alt', 'structured_data', 'job_posting', 'hreflang', 'broken_link', 'expired_job', 'redirect', 'sitemap', 'empty_landing',
    ];

    public $timestamps = false;

    protected $fillable = ['check', 'path', 'status', 'context', 'checked_at'];

    protected function casts(): array
    {
        return ['context' => 'array', 'checked_at' => 'datetime'];
    }
}
