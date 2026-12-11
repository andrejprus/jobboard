<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Models\Users\User;
use Database\Factories\Companies\CompanyDocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CompanyDocumentType $type
 * @property CompanyDocumentVisibility $visibility
 * @property array<string, string>|null $translations
 */
final class CompanyDocument extends Model
{
    /** @use HasFactory<CompanyDocumentFactory> */
    use HasFactory;

    protected $fillable = ['uploaded_by', 'type', 'visibility', 'title', 'filename', 'path', 'mime', 'size_bytes', 'translations'];

    protected $hidden = ['path', 'uploaded_by'];

    protected function casts(): array
    {
        return ['type' => CompanyDocumentType::class, 'visibility' => CompanyDocumentVisibility::class, 'translations' => 'array'];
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

    /** @param Builder<self> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('visibility', CompanyDocumentVisibility::Public)
            ->whereIn('type', array_filter(CompanyDocumentType::cases(), fn (CompanyDocumentType $type) => $type->mayPublish()));
    }
}
