<?php

namespace App\Actions\Settings\Sections;

use App\Models\Settings\JobDetailSection;
use App\Services\Audit\AuditLogger;
use App\Support\Settings\Sections\JobDetailSectionLayout;
use Illuminate\Support\Facades\DB;

final readonly class UpdateJobDetailSections
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(JobDetailSectionLayout $changes): JobDetailSectionLayout
    {
        return DB::transaction(function () use ($changes): JobDetailSectionLayout {
            // Take the write lock before reading so SQLite writers use the same order as row-locking databases.
            JobDetailSection::installDefault();
            $row = JobDetailSection::query()->lockForUpdate()->findOrFail(JobDetailSection::PAGE);
            $previous = $row->layout();
            abort_if($changes->revision !== $previous->revision, 409, __('api_errors.conflict'));

            if ($changes->sections === $previous->sections) {
                return $previous;
            }

            $row->update(['revision' => $previous->revision + 1, 'sections' => $changes->sections]);
            $this->audit->record('platform.job_detail_sections_updated', null, [
                'page' => JobDetailSection::PAGE,
                'revision' => $row->revision,
                'before' => $previous->sections,
                'after' => $changes->sections,
            ]);

            return $row->layout();
        }, attempts: 5);
    }
}
