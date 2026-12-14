<?php

namespace Database\Seeders;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use Database\Seeders\Support\InitialAccounts;
use Database\Seeders\Support\MediaFiles;
use Database\Seeders\Support\Workplace;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

final class DevelopmentImagesSeeder extends Seeder
{
    private const WORKPLACES = ['software', 'design', 'finance', 'logistics', 'retail', 'hospitality', 'manufacturing', 'energy'];

    public function run(ManageCompanyMedia $media, Workplace $workplace): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $this->call([SystemImagesSeeder::class, TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $companies = InitialAccounts::companies()
            ->with(['user', 'publicProfile'])->lazyById(50);
        foreach ($companies as $company) {
            $this->company($media, $company);
            $workplace->assignJobs($company, self::scene($company));
        }
    }

    public static function scene(Company $company): string
    {
        $hash = hexdec(substr(hash('sha256', $company->slug), 0, 4));

        return $company->slug === 'tech-corp' ? 'software' : self::WORKPLACES[$hash % count(self::WORKPLACES)];
    }

    private function company(ManageCompanyMedia $media, Company $company): void
    {
        $profile = $company->publicProfile;
        $scene = self::scene($company);
        if (blank($company->logo)) {
            MediaFiles::upload(MediaFiles::logo($company->slug), 'company-mark.webp',
                fn (UploadedFile $file) => $media->upload($company, $company->user, CompanyMediaType::Logo, $file, preserveFeatured: true));
        }
        if (blank($profile?->cover_url)) {
            $media->upload($company, $company->user, CompanyMediaType::Cover, MediaFiles::image($scene), preserveFeatured: true);
        }
        if (empty($profile->office_photos) && ! in_array(CompanyMediaType::Office->value, $profile->media ?? [], true)) {
            $media->upload($company, $company->user, CompanyMediaType::Office, MediaFiles::image($scene));
            $media->upload($company, $company->user, CompanyMediaType::Office,
                MediaFiles::image(in_array($scene, ['logistics', 'manufacturing', 'energy'], true) ? 'construction' : 'onboarding'));
        }
    }
}
