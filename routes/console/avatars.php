<?php

use App\Models\Avatars\AvatarAsset;
use App\Queries\Avatars\AvatarCoverage;
use App\Services\Avatars\TablerAvatarCatalog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Console\Command;

$runImport = static function (Command $command, TablerAvatarCatalog $catalog, bool $dryRun): int {
    try {
        $summary = $catalog->import($dryRun);
    } catch (DomainException $exception) {
        $command->error($exception->getMessage());

        return 1;
    }

    $command->line(json_encode($summary, JSON_THROW_ON_ERROR));

    return 0;
};

Artisan::command('avatars:import {--source=tabler}', function (TablerAvatarCatalog $catalog) use ($runImport): int {
    if ($this->option('source') !== 'tabler') {
        $this->error('Supported source: tabler.');

        return 1;
    }

    return $runImport($this, $catalog, false);
})->purpose('Import the locally prepared Tabler avatars');

Artisan::command('avatars:sync {--dry-run}', function (TablerAvatarCatalog $catalog) use ($runImport): int {
    return $runImport($this, $catalog, (bool) $this->option('dry-run'));
})->purpose('Compare or synchronize the local Tabler collection');

Artisan::command('avatars:coverage', function (AvatarCoverage $coverage): void {
    $this->line(json_encode($coverage->measure(), JSON_THROW_ON_ERROR));
})->purpose('Measure avatar coverage of demonstration accounts');

foreach (['avatars:validate', 'avatars:statistics', 'avatars:duplicates', 'avatars:missing'] as $name) {
    Artisan::command($name, function (TablerAvatarCatalog $catalog) use ($name): int {
        $audit = $catalog->audit();
        $result = match ($name) {
            'avatars:duplicates' => ['duplicates' => $audit['duplicates']],
            'avatars:missing' => ['missing' => $audit['missing'], 'corrupt' => $audit['corrupt']],
            'avatars:statistics' => [...$audit, 'assignable' => AvatarAsset::query()->where('assignable', true)->count()],
            default => $audit,
        };
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return $name === 'avatars:validate'
            && ($audit['missing'] !== [] || $audit['duplicates'] !== [] || $audit['corrupt'] !== []) ? 1 : 0;
    })->purpose('Inspect local avatar media and stored checksums');
}
