<?php

namespace App\Console\Commands\Localization;

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationExchangeFormat;
use App\Models\Users\User;
use App\Rules\Fields;
use App\Services\TranslationManagement\TranslationExchange;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TranslationImportCommand extends Command
{
    protected $name = 'translations:import';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.translation_import.description'));
    }

    /** @return list<InputArgument> */
    protected function getArguments(): array
    {
        return [
            new InputArgument('locale', InputArgument::REQUIRED, __('console.exchange.locale')),
            new InputArgument('file', InputArgument::REQUIRED, __('console.translation_import.file')),
        ];
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('as-user', null, InputOption::VALUE_OPTIONAL, __('console.exchange.as_user')),
            new InputOption('format', null, InputOption::VALUE_OPTIONAL, __('console.exchange.format')),
            new InputOption('key-column', null, InputOption::VALUE_OPTIONAL, __('console.translation_import.key_column')),
            new InputOption('text-column', null, InputOption::VALUE_OPTIONAL, __('console.translation_import.text_column')),
            new InputOption('apply', null, InputOption::VALUE_NONE, __('console.translation_import.apply')),
        ];
    }

    public function handle(TranslationExchange $exchange, Request $request): int
    {
        $actorId = filter_var($this->option('as-user'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $actor = $actorId === false ? null : User::query()->find($actorId);
        if ($actor === null || $actor->isBlocked() || Gate::forUser($actor)->denies(TranslationPermission::Import->value)) {
            $this->error(__('api_errors.forbidden'));

            return self::FAILURE;
        }

        $locale = (string) $this->argument('locale');
        $file = (string) $this->argument('file');
        $format = TranslationExchange::localFileFormat($file, $this->option('format'));
        $path = realpath($file);
        $keyColumn = $this->option('key-column');
        $textColumn = $this->option('text-column');
        $hasMapping = $keyColumn !== null || $textColumn !== null;
        if ($format === null || $path === false || ! is_file($path) || ! is_readable($path)
            || filesize($path) > TranslationExchange::MAX_INPUT_KIB * 1024 || ! preg_match(Fields::LOCALE_PATTERN, $locale)
            || ($hasMapping && ($format !== TranslationExchangeFormat::Csv || $keyColumn === null || $textColumn === null))) {
            $this->error(__('translations.errors.import_invalid'));

            return self::FAILURE;
        }

        $dryRun = ! $this->option('apply');
        $original = $request->getUserResolver();
        $request->setUserResolver(static fn (): User => $actor);
        try {
            $result = $format === TranslationExchange::JSON_FORMAT
                ? $exchange->importJson($actor, $locale, $path, $dryRun)
                : $exchange->import($actor, $locale, $format, $path, $dryRun, $keyColumn, $textColumn);
        } catch (ValidationException $problem) {
            $this->error(json_encode($problem->errors(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            return self::FAILURE;
        } catch (HttpExceptionInterface $problem) {
            $this->error($problem->getMessage() ?: __('api_errors.request_failed'));

            return self::FAILURE;
        } finally {
            $request->setUserResolver($original);
        }

        $this->line(json_encode([...$result, 'issues' => (object) $result['issues']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $result['invalid'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
