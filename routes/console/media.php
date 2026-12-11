<?php

use App\Queries\Media\MediaAudit;
use App\Support\Media\StudioMedia;
use Illuminate\Support\Facades\Artisan;

Artisan::command('media:validate', function (): int {
    $errors = StudioMedia::check();
    $this->line(json_encode(['assets' => count(StudioMedia::entries()), 'issues' => $errors], JSON_THROW_ON_ERROR));
    if ($errors === []) {
        $this->info('MEDIA VERIFIED');
    }

    return $errors === [] ? 0 : 1;
})->purpose('Validate the bundled media manifest and its files');

foreach ([
    'audit' => null, 'report' => null, 'coverage' => ['counts', 'relationships'],
    'missing' => ['missing'], 'duplicates' => ['duplicate_bytes'],
    'relationships' => ['relationships'], 'permissions' => ['non_private'], 'translations' => ['translation_gaps'],
] as $command => $sections) {
    Artisan::command('media:'.$command, function (MediaAudit $audit) use ($sections): int {
        $report = $audit->inspect();
        $result = $sections === null ? $report : array_intersect_key($report, array_fill_keys($sections, true));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return match ($sections) {
            null => empty($report['manifest_issues']) && empty($report['missing']) && empty($report['invalid'])
                && empty($report['non_private']) && $report['relationships']['orphans'] === 0 ? 0 : 1,
            ['relationships'] => $report['relationships']['orphans'] === 0 ? 0 : 1,
            default => ! in_array($sections, [['missing'], ['non_private'], ['translation_gaps']], true)
                || empty($report[$sections[0]]) ? 0 : 1,
        };
    })->purpose('Inspect public images, private attachments and their relationships');
}

Artisan::command('media:optimize {--dry-run}', function (MediaAudit $audit): int {
    if (! $this->option('dry-run')) {
        $this->error('Use --dry-run to inspect oversized images.');

        return 2;
    }
    $this->line(json_encode($audit->inspect()['optimization_candidates'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Report images that may benefit from optimization');
