<?php

declare(strict_types=1);

use App\Services\Avatars\TablerAvatarCatalog;
use App\Services\JobCategories\EditorialBranches;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Icons\LucideIconCatalog;
use App\Support\Media\StudioMedia;
use App\Support\Settings\EscoDataset;
use App\Support\Settings\SystemSeedCatalog;
use Illuminate\Contracts\Console\Kernel;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$locales = array_keys(SystemSeedCatalog::languages()['locales']);
$lpk = LpkDataset::read($locales);
if ($lpk->issues !== []) {
    throw new RuntimeException('LPK '.implode(', ', array_slice($lpk->issues, 0, 5)));
}

$report = (new OccupationRelease)->inspect(EscoDataset::open(database_path('data/occupations')));
if (! EditorialBranches::read() || ! LucideIconCatalog::manifest()['icons']) {
    throw new RuntimeException('Missing taxonomy branches or icons.');
}
if ($errors = StudioMedia::check()) {
    throw new RuntimeException('Media '.implode(', ', array_slice(array_keys($errors), 0, 5)));
}

echo json_encode([
    'languages' => count($locales),
    'occupations' => $report['concepts']['professions'],
    'avatars' => (new TablerAvatarCatalog)->verifySources(),
    'scenes' => count(StudioMedia::entries()),
], JSON_THROW_ON_ERROR);
