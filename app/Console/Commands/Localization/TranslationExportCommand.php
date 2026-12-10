<?php

namespace App\Console\Commands\Localization;

use App\Enums\Localization\TranslationPermission;
use App\Models\Users\User;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationExchange;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TranslationExportCommand extends Command
{
    protected $name = 'translations:export';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.translation_export.description'));
    }

    /** @return list<InputArgument> */
    protected function getArguments(): array
    {
        return [
            new InputArgument('locale', InputArgument::REQUIRED, __('console.exchange.locale')),
            new InputArgument('file', InputArgument::REQUIRED, __('console.translation_export.file')),
        ];
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('as-user', null, InputOption::VALUE_OPTIONAL, __('console.exchange.as_user')),
            new InputOption('format', null, InputOption::VALUE_OPTIONAL, __('console.exchange.format')),
            new InputOption('group', null, InputOption::VALUE_OPTIONAL, __('console.translation_export.group')),
            new InputOption('page', null, InputOption::VALUE_OPTIONAL, __('console.translation_export.page')),
        ];
    }

    public function handle(TranslationExchange $exchange): int
    {
        $actorId = filter_var($this->option('as-user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = $actorId === false ? null : User::query()->find($actorId);
        if ($actor === null || $actor->isBlocked() || Gate::forUser($actor)->denies(TranslationPermission::Export->value)) {
            $this->error(__('api_errors.forbidden'));

            return self::FAILURE;
        }

        $locale = (string) $this->argument('locale');
        $file = (string) $this->argument('file');
        $format = TranslationExchange::localFileFormat($file, $this->option('format'));
        $folder = realpath(dirname($file));
        $group = $this->option('group');
        $pageOption = $this->option('page');
        $page = $pageOption === null ? null : filter_var($pageOption, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1_000_000]]);
        if ($format === null || $folder === false || ! is_dir($folder) || ! preg_match(Fields::LOCALE_PATTERN, $locale)
            || ($group !== null && ! preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $group)) || $page === false) {
            $this->error(__('api_errors.validation_failed'));

            return self::FAILURE;
        }

        try {
            $result = $format === TranslationExchange::JSON_FORMAT
                ? $exchange->exportJson($actor, $locale, $group, $page)
                : $exchange->export($actor, $locale, $format, $group, $page);
        } catch (HttpExceptionInterface $problem) {
            $this->error($problem->getMessage() ?: __('api_errors.request_failed'));

            return self::FAILURE;
        }

        if (! $this->write($folder, basename($file), $result['contents'])) {
            $this->error(__('errors.document_store_failed'));

            return self::FAILURE;
        }

        $this->line(json_encode(['locale' => $locale, 'page' => $page, 'pages' => $result['pages']], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function write(string $folder, string $name, string $contents): bool
    {
        $temporary = @tempnam($folder, '.translations-');
        if ($temporary === false) {
            return false;
        }

        try {
            return dirname($temporary) === $folder && @file_put_contents($temporary, $contents) === strlen($contents)
                && @link($temporary, $folder.DIRECTORY_SEPARATOR.$name);
        } finally {
            unlink($temporary);
        }
    }
}
