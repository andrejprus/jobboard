<?php

namespace Database\Seeders;

use App\Models\Settings\JobDetailSection;
use App\Support\Settings\Sections\JobDetailSectionLayout;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class JobDetailSectionsSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            JobDetailSection::installDefault();
            $row = JobDetailSection::query()->lockForUpdate()->findOrFail(JobDetailSection::PAGE);
            $rawSections = $row->getAttribute('sections');
            $sections = is_array($rawSections) ? $rawSections : [];
            $missing = array_diff(JobDetailSectionLayout::keys(), JobDetailSectionLayout::installedKeys($sections));

            if ($missing !== []) {
                foreach ($missing as $key) {
                    $sections[] = ['key' => $key, 'visible' => true];
                }

                $row->update(['revision' => $row->revision + 1, 'sections' => $sections]);
            }
        }, attempts: 5);
    }
}
