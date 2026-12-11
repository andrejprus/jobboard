<?php

namespace App\Models\Companies;

use App\Enums\Companies\HiringStageDurationUnit;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewType;
use App\Models\JobCategories\ReferenceEntry;
use Database\Factories\Companies\CompanyHiringStageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CompanyHiringStage extends Model
{
    /** @use HasFactory<CompanyHiringStageFactory> */
    use HasFactory;

    public const array FIELDS = [
        'parent_id', 'stage_type_id', 'name', 'description', 'translations', 'interview_type',
        'interview_format', 'estimated_duration', 'duration_unit', 'is_optional', 'is_public', 'sort_order',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'translations' => 'array',
            'interview_type' => InterviewType::class,
            'interview_format' => InterviewFormat::class,
            'duration_unit' => HiringStageDurationUnit::class,
            'estimated_duration' => 'integer',
            'is_optional' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function stageType(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'stage_type_id');
    }
}
