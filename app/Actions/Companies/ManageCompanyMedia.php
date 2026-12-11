<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Users\User;
use App\Services\Companies\CompanyMedia;
use App\Services\Notifications\RecruitmentActivity;
use App\Support\Integrations\WebpImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class ManageCompanyMedia
{
    public function upload(Company $target, User $actor, CompanyMediaType $type, UploadedFile $image, bool $preserveFeatured = false): array
    {
        $companyId = $target->id;
        $encoded = WebpImage::fromUpload($image);
        $file = Str::uuid()->toString().'.webp';
        $disk = Storage::disk('local');
        $path = CompanyMedia::path($companyId, $file);
        try {
            if ($disk->put($path, $encoded->bytes) === false) {
                throw new RuntimeException(__('errors.document_store_failed'));
            }
            $stored = DB::transaction(function () use ($actor, $companyId, $type, $file, $preserveFeatured): ?array {
                $company = Company::query()->lockForUpdate()->findOrFail($companyId);
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $companyId]);
                if ($preserveFeatured && filled(match ($type) {
                    CompanyMediaType::Logo => $company->logo,
                    CompanyMediaType::Cover => $profile->cover_url,
                    default => null,
                })) {
                    return null;
                }
                $media = $profile->media ?? [];
                $sameType = array_keys($media, $type->value, true);
                if ($type->isGallery() && count($sameType) >= CompanyMediaType::OFFICE_PHOTO_LIMIT) {
                    throw ValidationException::withMessages(['image' => __('validation.max.array', [
                        'attribute' => __('runtime.validation.image'), 'max' => CompanyMediaType::OFFICE_PHOTO_LIMIT,
                    ])]);
                }

                $replaced = $type->isGallery() ? [] : $sameType;
                $metadata = $profile->media_metadata ?? [];
                $previous = $replaced === [] ? null : ($metadata[end($replaced)] ?? null);
                foreach ($replaced as $existing) {
                    unset($media[$existing], $metadata[$existing]);
                }
                if ($previous !== null) {
                    $metadata[$file] = $previous;
                }

                $url = CompanyMedia::url($companyId, $file);
                $this->setFeatured($company, $profile, $type, $url);
                $media[$file] = $type->value;
                $profile->media = $media;
                $profile->media_metadata = $metadata;
                $profile->save();
                RecruitmentActivity::record($companyId, $actor->id, 'company.media_uploaded', 'company', $companyId, ['type' => $type->value]);

                return ['replaced' => $replaced, 'metadata' => $metadata[$file] ?? []];
            }, attempts: 3);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }

        if ($stored === null) {
            $disk->delete($path);

            return [];
        }

        foreach ($stored['replaced'] as $existing) {
            $disk->delete(CompanyMedia::path($companyId, $existing));
        }

        return CompanyMedia::asset($companyId, $file, $type, $stored['metadata']);
    }

    /** @param array<string, mixed> $changes */
    public function updateMetadata(Company $target, User $actor, string $file, array $changes): array
    {
        return DB::transaction(function () use ($target, $actor, $file, $changes): array {
            $company = Company::query()->lockForUpdate()->findOrFail($target->id);
            $profile = $company->publicProfile()->firstOrFail();
            abort_unless(CompanyMedia::isAttached($company, $profile, $file), 404);
            $type = CompanyMediaType::from($profile->media[$file]);
            $metadata = $profile->media_metadata ?? [];
            $values = array_replace_recursive($metadata[$file] ?? [], $changes);
            foreach (['focal_x', 'focal_y'] as $coordinate) {
                if (isset($values[$coordinate])) {
                    $values[$coordinate] = (float) $values[$coordinate];
                }
            }
            foreach (['sort_order', 'location_id', 'department_id'] as $field) {
                if (isset($values[$field])) {
                    $values[$field] = (int) $values[$field];
                }
            }

            if ($type === CompanyMediaType::Logo && ($values['visibility'] ?? CompanyDocumentVisibility::Public->value) !== CompanyDocumentVisibility::Public->value) {
                throw ValidationException::withMessages(['visibility' => __('validation.in', ['attribute' => __('validation.attributes.visibility')])]);
            }
            if ((($values['focal_x'] ?? null) === null) !== (($values['focal_y'] ?? null) === null)) {
                $missing = ($values['focal_x'] ?? null) === null ? 'focal_x' : 'focal_y';
                throw ValidationException::withMessages([$missing => __('validation.required', ['attribute' => __('validation.attributes.'.$missing)])]);
            }
            $metadata[$file] = $values;
            $profile->media_metadata = $metadata;
            $profile->save();
            RecruitmentActivity::record($company->id, $actor->id, 'company.media_updated', 'company', $company->id, ['type' => $type->value]);

            return CompanyMedia::asset($company->id, $file, $type, $values);
        }, attempts: 3);
    }

    public function remove(Company $target, User $actor, string $file): void
    {
        $companyId = $target->id;
        DB::transaction(function () use ($actor, $companyId, $file): void {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $profile = CompanyProfile::findOrFail($companyId);
            $media = $profile->media ?? [];
            abort_unless(isset($media[$file]), 404);

            $type = $media[$file];
            if (CompanyMedia::isAttached($company, $profile, $file)) {
                $this->setFeatured($company, $profile, CompanyMediaType::from($type), null);
            }
            $metadata = $profile->media_metadata ?? [];
            unset($media[$file], $metadata[$file]);
            $profile->media_metadata = $metadata;
            $profile->media = $media;
            $profile->save();
            RecruitmentActivity::record($companyId, $actor->id, 'company.media_removed', 'company', $companyId, ['type' => $type]);
        }, attempts: 3);

        Storage::disk('local')->delete(CompanyMedia::path($companyId, $file));
    }

    private function setFeatured(Company $company, CompanyProfile $profile, CompanyMediaType $type, ?string $url): void
    {
        if ($type === CompanyMediaType::Logo) {
            $company->update(['logo' => $url]);
        }
        if ($type === CompanyMediaType::Cover) {
            $profile->cover_url = $url;
        }
    }
}
