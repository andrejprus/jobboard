<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationImport;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use Illuminate\Support\LazyCollection;

final readonly class TaxonomyExchange
{
    public function __construct(private OccupationRelease $release, private OccupationMerges $merges) {}

    /** @return array{version:string,checksum:string,editorial_checksum:string,installed:bool,concepts:array<string,int>} */
    public function preview(): array
    {
        $dataset = EscoDataset::open(database_path('data/occupations'));
        $report = $this->release->inspect($dataset);

        return [
            'version' => $report['version'],
            'checksum' => $report['checksum'],
            'editorial_checksum' => $report['editorial']['checksum'],
            'installed' => OccupationImport::query()->where([
                'statistics->editorial->checksum' => $report['editorial']['checksum'],
                'source' => 'esco', 'locale' => '*', 'version' => $report['version'], 'checksum' => $report['checksum'],
            ])->exists(),
            'concepts' => $report['concepts'],
        ];
    }

    public function context(int $entry): ReferenceEntry
    {
        $record = ReferenceEntry::query()->whereIn('kind', TaxonomyQuality::KINDS)
            ->with(['merge', 'sourceRecords', 'occupationReferences.sourceRecords:id,reference_id,source,classification_code', 'occupationReferences' => static fn ($references) => $references
                ->wherePivot('enabled', true)->wherePivot('kind', OccupationLinkKind::Classification)
                ->where($references->getModel()->qualifyColumn('kind'), 'isco_groups')
                ->select($references->getModel()->qualifyColumns(['id', 'code', 'name', 'labels']))])
            ->findOrFail($entry, ['id', 'kind', 'name', 'code', 'active', 'labels', 'description_labels', 'description_revisions']);
        $record->setAttribute('merge_eligible', $record->kind === 'professions' && $record->active
            && $record->sourceRecords->isEmpty() && $this->merges->authored($entry));

        return $record;
    }

    /** @return LazyCollection<int, ReferenceEntry> */
    public function export(?string $kind): LazyCollection
    {
        return ReferenceEntry::query()
            ->whereIn('kind', TaxonomyQuality::KINDS)
            ->when($kind, static fn ($entries) => $entries->where('kind', $kind))
            ->with([
                'outgoingLinks:occupation_id,reference_id,kind,enabled',
                'synonyms:id,reference_id,locale,name,kind,source,active',
                'sourceRecords:id,reference_id,source,uri,classification_code,version',
            ])->lazyById(64);
    }
}
