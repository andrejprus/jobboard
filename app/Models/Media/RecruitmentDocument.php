<?php

namespace App\Models\Media;

use App\Enums\Media\DocumentPurpose;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Policies\Media\RecruitmentDocumentPolicy;
use Database\Factories\Media\RecruitmentDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property DocumentPurpose $purpose */
#[UsePolicy(RecruitmentDocumentPolicy::class)]
#[UseFactory(RecruitmentDocumentFactory::class)]
final class RecruitmentDocument extends Model
{
    /** @use HasFactory<RecruitmentDocumentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['name'];

    protected $hidden = ['subject_type', 'subject_id', 'company_id', 'job_id', 'application_id', 'candidate_id', 'uploaded_by', 'path', 'sha256', 'sample_key'];

    protected function casts(): array
    {
        return ['purpose' => DocumentPurpose::class, 'size_bytes' => 'integer'];
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
