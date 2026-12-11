<?php

namespace App\Console\Commands\Companies;

use App\Http\Requests\Companies\PublicCompanyPageRequest;
use App\Services\Companies\CompanyAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

final class CompanyAuditCommand extends Command
{
    protected $signature = 'companies:audit {--json}';

    protected $aliases = ['companies:validate', 'companies:fields', 'companies:coverage', 'companies:relationships',
        'companies:translations', 'companies:filters', 'companies:media', 'companies:documents', 'companies:duplicates', 'companies:report'];

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('company_admin.audit_description'));
    }

    public function handle(CompanyAudit $audit): int
    {
        return $this->runAudit(str($this->input->getFirstArgument() ?? 'companies:audit')->after('companies:')->toString(), $audit);
    }

    public function runAudit(string $part, CompanyAudit $audit): int
    {
        $routes = static fn () => collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_contains((string) $route->getName(), 'compan'))->map(fn ($route) => [
            'name' => $route->getName(), 'uri' => $route->uri(), 'methods' => $route->methods(),
        ])->values()->all();
        $result = match ($part) {
            'validate' => $audit->validate(),
            'fields' => $audit->fields(),
            'coverage' => $audit->coverage(),
            'relationships' => $audit->relationships(),
            'translations' => $audit->translations(),
            'filters' => array_keys(app(PublicCompanyPageRequest::class)->rules()),
            'media' => $audit->media(),
            'documents' => $audit->documents(),
            'duplicates' => $audit->duplicates(),
            default => [
                'coverage' => $audit->coverage(), 'issues' => $audit->validate(), 'translations' => $audit->translations(),
                'media' => $audit->media(), 'documents' => $audit->documents(), 'routes' => $routes(),
                'filters' => array_keys(app(PublicCompanyPageRequest::class)->rules()),
                ...($part === 'report' ? ['fields' => $audit->fields()] : []),
            ],
        };
        $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)));

        return $part === 'validate' && array_sum($result) > 0 ? self::FAILURE : self::SUCCESS;
    }
}
