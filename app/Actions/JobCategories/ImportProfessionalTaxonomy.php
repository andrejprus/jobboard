<?php

namespace App\Actions\JobCategories;

use App\Exceptions\ApiProblem;
use App\Queries\JobCategories\TaxonomyExchange;
use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use Database\Seeders\OccupationCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class ImportProfessionalTaxonomy
{
    public function __construct(
        private TaxonomyExchange $exchange,
        private OccupationCatalogSeeder $seeder,
        private AuditLogger $audit,
    ) {}

    /** @return array{version:string,checksum:string,editorial_checksum:string,installed:bool,concepts:array<string,int>} */
    public function handle(string $checksum, ?string $editorialChecksum = null): array
    {
        $lock = Cache::lock('taxonomy:install:esco', 600);
        if (! $lock->get()) {
            throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_release_in_progress');
        }

        try {
            $preview = $this->exchange->preview();
            $this->checkRelease($checksum, $preview['checksum']);
            if ($editorialChecksum !== null) {
                $this->checkRelease($editorialChecksum, $preview['editorial_checksum']);
            }
            if ($preview['installed']) {
                return $preview;
            }

            return DB::transaction(function () use ($checksum, $preview): array {
                $path = database_path('data/occupations');
                $this->seeder->setContainer(app())->__invoke(['datasetPath' => $path]);
                // A publication may change the server package while the import is running.
                $this->checkRelease($checksum, EscoDataset::open($path)->checksum());
                $this->checkRelease($preview['editorial_checksum'], OccupationRelease::editorialChecksum());
                $this->audit->record('reference.occupation_release_imported', null, [
                    'version' => $preview['version'], 'checksum' => $checksum, 'editorial_checksum' => $preview['editorial_checksum'],
                ]);

                return [...$preview, 'installed' => true];
            });
        } finally {
            $lock->release();
        }
    }

    private function checkRelease(string $expected, string $actual): void
    {
        if (! hash_equals($expected, $actual)) {
            throw ApiProblem::translated(409, 'api_errors.conflict', code: 'occupation_release_changed');
        }
    }
}
