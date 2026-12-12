<?php

namespace App\Console\Commands\JobCategories;

use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Queries\JobCategories\TaxonomyQuality;
use App\Services\JobCategories\EditorialBranches;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'taxonomy:check', aliases: self::COMMANDS)]
final class TaxonomyCommand extends Command
{
    public const COMMANDS = [
        'taxonomy:discover', 'taxonomy:validate', 'taxonomy:statistics', 'taxonomy:duplicates', 'taxonomy:relationships',
        'taxonomy:translations', 'taxonomy:coverage', 'taxonomy:check-isco', 'taxonomy:check-nace',
    ];

    protected $name = 'taxonomy:check';

    protected $aliases = self::COMMANDS;

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.taxonomy.description'));
    }

    protected function getOptions(): array
    {
        return [
            new InputOption('examples', null, InputOption::VALUE_REQUIRED, __('console.taxonomy.examples'), '10'),
            new InputOption('json', null, InputOption::VALUE_NONE, __('console.machine_json')),
        ];
    }

    public function handle(OccupationRelease $release, TaxonomyQuality $quality): int
    {
        $command = $this->input->getFirstArgument() ?: $this->getName();
        $limit = filter_var($this->option('examples'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if ($limit === false) {
            $this->error(__('console.taxonomy.examples'));

            return self::INVALID;
        }
        $dataset = EscoDataset::open(database_path('data/occupations'));
        $releaseData = $release->inspect($dataset);
        $tree = EditorialBranches::read();
        $expected = $releaseData['concepts'];
        $report = [
            'command' => $command, 'release' => $releaseData,
            'editorial' => ['categories' => count($tree), 'subcategories' => array_sum(array_map(count(...), $tree))],
        ];
        if ($command === 'taxonomy:discover') {
            return $this->report($report, []);
        }

        $summary = $quality->summary();
        $report['installed'] = $summary;
        $totals = $summary['counts'];
        $issues = $summary['problems'];
        $scope = match ($command) {
            'taxonomy:duplicates' => ['duplicate_codes'],
            'taxonomy:relationships' => ['invalid_parent', 'without_category', 'missing_classification'],
            'taxonomy:check-isco' => ['missing_classification'],
            'taxonomy:translations' => ['missing_labels'],
            'taxonomy:validate', 'taxonomy:check' => ['invalid_parent', 'without_category', 'duplicate_codes', 'missing_classification'],
            default => [],
        };
        $errors = [];
        foreach ($issues as $name => $count) {
            if ($count > 0) {
                if (in_array($name, $scope, true)) {
                    $errors[$name] = $count;
                }
                if ($limit) {
                    $report['examples'][$name] = $quality->entries($name, $summary['locales'])->orderBy('id')->limit($limit)
                        ->get(['id', 'kind', 'code'])->map->only(['id', 'kind', 'code'])->values()->all();
                }
            }
        }

        if (in_array($command, ['taxonomy:check', 'taxonomy:validate', 'taxonomy:check-nace', 'taxonomy:check-isco'], true)) {
            $sources = match ($command) {
                'taxonomy:check-isco' => ['isco-08' => $expected['isco']],
                'taxonomy:check-nace' => ['nace-2-1' => $expected['nace']],
                default => [
                    'isco-08' => $expected['isco'], 'nace-2-1' => $expected['nace'],
                    'esco' => $expected['professions'] + $expected['skills'] + $expected['skill_groups'],
                ],
            };
            foreach ($sources as $source => $count) {
                $present = ReferenceSourceRecord::query()->where('source', $source)->has('reference')->count();
                $report['sources'][$source] = $present;
                if ($present < $count) {
                    $errors[$source] = $count - $present;
                }
            }
            foreach (['isco-08' => ['isco', 'isco_groups'], 'nace-2-1' => ['nace', 'industries']] as $source => [$file, $kind]) {
                if (isset($sources[$source])) {
                    $invalid = $this->invalidClassifications($dataset, $source, $file, $kind);
                    if ($invalid !== 0) {
                        $errors[$source.'_identity_or_parent'] = $invalid;
                    }
                }
            }
            foreach (isset($sources['esco']) ? ['professions', 'skills', 'skill_groups'] : [] as $kind) {
                $present = ReferenceSourceRecord::query()->where('source', 'esco')->whereRelation('reference', 'kind', $kind)->count();
                $report['esco_concepts'][$kind] = $present;
                if ($present < $expected[$kind]) {
                    $errors['esco_missing_'.$kind] = $expected[$kind] - $present;
                }
            }
        }

        if (in_array($command, ['taxonomy:check', 'taxonomy:validate', 'taxonomy:relationships'], true)) {
            $broken = OccupationReferenceLink::query()->where(static fn ($q) => $q->doesntHave('occupation')
                ->orDoesntHave('reference')->orWhereColumn('reference_id', 'occupation_id'))->count();
            if ($broken) {
                $errors['broken_links'] = $broken;
            }
            if ($totals['esco_occupations'] < $expected['professions']) {
                $errors['missing_occupations'] = $expected['professions'] - $totals['esco_occupations'];
            }
        }

        if (in_array($command, ['taxonomy:translations', 'taxonomy:check'], true) && $summary['translations']['missing']) {
            $errors['translations'] = $summary['translations']['missing'];
        }

        return $this->report($report, $errors);
    }

    private function invalidClassifications(EscoDataset $dataset, string $source, string $file, string $kind): int
    {
        $installed = ReferenceSourceRecord::query()->where('source', $source)->with('reference:id,kind,parent_id')
            ->get(['uri', 'reference_id', 'classification_code'])->keyBy('uri');
        $invalid = 0;
        foreach ($dataset->records($file) as $record) {
            $current = $installed->get($record['uri']);
            $parent = $record['parents'][0] ?? null;
            $expectedParent = $parent === null ? null : $installed->get($parent)?->reference_id;

            if ($current?->classification_code !== $record['code'] || $current->reference?->kind !== $kind
                || ($parent !== null && $expectedParent === null) || $current->reference->parent_id !== $expectedParent) {
                $invalid++;
            }
        }

        return $invalid;
    }

    private function report(array $report, array $errors): int
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
        $this->output->writeln(json_encode([...$report, 'errors' => $errors], $flags | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)), OutputInterface::OUTPUT_RAW);

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }
}
