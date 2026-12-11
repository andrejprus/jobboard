<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Users\User;
use App\Services\Companies\CompanyMedia;
use App\Services\Notifications\RecruitmentActivity;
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
        $extension = array_search($image->getMimeType(), CompanyMedia::MIME_TYPES, true);
        if (! is_string($extension)) {
            throw ValidationException::withMessages(['image' => __('validation.image', ['attribute' => __('runtime.validation.image')])]);
        }

        $file = Str::uuid()->toString().'.'.$extension;
        $disk = Storage::disk('local');
        $path = CompanyMedia::path($companyId, $file);
        try {
            if ($disk->putFileAs(dirname($path), $image, $file) === false) {
                throw new RuntimeException(__('errors.document_store_failed'));
            }
            $replaced = DB::transaction(function () use ($actor, $companyId, $type, $file, $preserveFeatured): ?array {
                $company = Company::query()->lockForUpdate()->findOrFail($companyId);
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $companyId]);
                if ($preserveFeatured && filled(match ($type) {
                    CompanyMediaType::Logo => $company->logo,
                    CompanyMediaType::Cover => $profile->cover_url,
                    CompanyMediaType::Office => null,
                })) {
                    return null;
                }
                $media = $profile->media ?? [];
                $sameType = array_keys($media, $type->value, true);
                if ($type === CompanyMediaType::Office && count($sameType) >= CompanyMediaType::OFFICE_PHOTO_LIMIT) {
                    throw ValidationException::withMessages(['image' => __('validation.max.array', [
                        'attribute' => __('runtime.validation.image'), 'max' => CompanyMediaType::OFFICE_PHOTO_LIMIT,
                    ])]);
                }

                $replaced = $type === CompanyMediaType::Office ? [] : $sameType;
                foreach ($replaced as $existing) {
                    unset($media[$existing]);
                }

                $url = CompanyMedia::url($companyId, $file);
                $this->setFeatured($company, $profile, $type, $url);
                $media[$file] = $type->value;
                $profile->media = $media;
                $profile->save();
                RecruitmentActivity::record($companyId, $actor->id, 'company.media_uploaded', 'company', $companyId, ['type' => $type->value]);

                return $replaced;
            }, attempts: 3);
        } catch (Throwable $failure) {
            $disk->delete($path);
            throw $failure;
        }

        if ($replaced === null) {
            $disk->delete($path);

            return [];
        }

        foreach ($replaced as $existing) {
            $disk->delete(CompanyMedia::path($companyId, $existing));
        }

        return CompanyMedia::asset($companyId, $file, $type);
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
            unset($media[$file]);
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
