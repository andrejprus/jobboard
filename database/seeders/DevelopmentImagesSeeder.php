<?php

namespace Database\Seeders;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Models\Users\User;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

final class DevelopmentImagesSeeder extends Seeder
{
    private const WORKPLACES = ['software', 'design', 'finance', 'logistics', 'retail', 'hospitality', 'manufacturing', 'energy'];

    public function run(ManageCompanyMedia $media): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->recognizeLegacyDemoUsers();
        $this->call([SystemImagesSeeder::class, TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $companies = Company::query()->whereHas('user', fn ($query) => $query->where('is_demo', true)->accountAvailable())
            ->with(['user', 'publicProfile'])->lazyById(50);
        foreach ($companies as $company) {
            $this->company($media, $company);
        }
    }

    private function recognizeLegacyDemoUsers(): void
    {
        // Earlier development seeds created these fixed fixtures before the demo flag existed.
        foreach (['employer' => 'Test Employer', 'candidate' => 'Test Seeker'] as $cabinet => $name) {
            $credentials = config("identity.development_sign_in.{$cabinet}");
            $user = User::query()->accountAvailable()->where('is_demo', false)
                ->where('email', $credentials['email'])->where('name', $name)
                ->when($cabinet === 'employer', fn ($query) => $query->whereRelation('company', 'slug', 'tech-corp'))
                ->first();

            if ($user?->cabinet() === $cabinet && Hash::check($credentials['password'], $user->getAuthPassword())) {
                $user->update(['is_demo' => true]);
            }
        }
    }

    private function company(ManageCompanyMedia $media, Company $company): void
    {
        $profile = $company->publicProfile;
        $hash = hexdec(substr(hash('sha256', $company->slug), 0, 4));
        $scene = $company->slug === 'tech-corp' ? 'software' : self::WORKPLACES[$hash % count(self::WORKPLACES)];
        if (blank($company->logo)) {
            DemoMediaFiles::upload(DemoMediaFiles::logo($company->slug), 'company-mark.webp',
                fn (UploadedFile $file) => $media->upload($company, $company->user, CompanyMediaType::Logo, $file, preserveFeatured: true));
        }
        if (blank($profile?->cover_url)) {
            $media->upload($company, $company->user, CompanyMediaType::Cover, DemoMediaFiles::image($scene), preserveFeatured: true);
        }
        if (empty($profile?->office_photos) && ! in_array(CompanyMediaType::Office->value, $profile?->media ?? [], true)) {
            $media->upload($company, $company->user, CompanyMediaType::Office, DemoMediaFiles::image($scene));
            $media->upload($company, $company->user, CompanyMediaType::Office,
                DemoMediaFiles::image(in_array($scene, ['logistics', 'manufacturing', 'energy'], true) ? 'construction' : 'onboarding'));
        }

        $asset = MediaAsset::query()->where('code', 'studio-'.$scene)->sole();
        foreach ($company->jobs()->whereDoesntHave('coverImage')->lazyById(50) as $job) {
            $job->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], ['media_asset_id' => $asset->id]);
        }
    }
}
