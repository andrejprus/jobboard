<?php

namespace Tests\Feature\Architecture;

use JobBoard\Architecture\BackendArchitecture;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/architecture/backend.php';

final class HttpBoundaryTest extends TestCase
{
    public function test_controller_cannot_construct_a_json_response_or_return_an_array(): void
    {
        $findings = (new BackendArchitecture)->inspectLayerBoundary('app/Http/Controllers/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use Illuminate\Http\JsonResponse;
            use Illuminate\Support\Facades\Response as Http;
            class Example {
                public function array() { return ['data' => []]; }
                public function wrapped() { return response()->json(['data' => []]); }
                public function facade() { return Http::json(['data' => []]); }
                public function constructor() { return new JsonResponse(['data' => []]); }
                public function selection($flag) { return match ($flag) { true => [], default => new ExampleResource([]) }; }
                public function implicit() { return response(['data' => []]); }
                public function resource() { return (new ExampleResource([]))->response()->setStatusCode(201); }
                public function download() { return response()->streamDownload(fn () => null, 'file.csv'); }
            }
            PHP);

        self::assertSame(array_fill(0, 6, 'controller-json-without-resource'), array_column($findings, 'rule'));
    }

    public function test_controller_inputs_must_come_from_validated_request_data(): void
    {
        $findings = (new BackendArchitecture)->inspectLayerBoundary('app/Http/Controllers/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use App\Http\Requests\Catalog\SearchRequest;
            use Illuminate\Http\Request as Input;
            use Illuminate\Support\Facades\Request as CurrentInput;
            class Example {
                public function index(SearchRequest $filters, Input $input) {
                    $filters->validated('page');
                    $filters->safe()->only(['sort']);
                    $input->header('Accept');
                    $input->user();
                    $filters->query('page');
                    $copy = $input;
                    $copy->only(['sort']);
                    request('filter');
                    CurrentInput::file('document');
                    request()->boolean('preview');
                    $input['filter'];
                }
            }
            PHP);

        self::assertSame(array_fill(0, 6, 'unvalidated-controller-input'), array_column($findings, 'rule'));
    }

    public function test_resource_serialization_cannot_read_raw_query_parameters(): void
    {
        $findings = (new BackendArchitecture)->inspectLayerBoundary('app/Http/Resources/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use Illuminate\Http\Request;
            use Illuminate\Http\Resources\Json\JsonResource;
            class Example extends JsonResource {
                public function toArray(Request $request): array {
                    return ['locale' => $request->input('locale'), 'viewer' => $request->user()];
                }
            }
            PHP);

        self::assertSame(['unvalidated-resource-input'], array_column($findings, 'rule'));
    }

    public function test_resource_serialization_cannot_embed_models_or_invoke_queries(): void
    {
        $check = new BackendArchitecture(['App\Models\Users\User' => []]);
        $findings = $check->inspect('app/Http/Resources/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use App\Queries\Identity\AccountQuery;
            use Illuminate\Http\Request;
            use Illuminate\Http\Resources\Json\JsonResource;
            class Example extends JsonResource {
                public function toArray(Request $request): array {
                    $this->resource->loadMissing('company');
                    AccountQuery::details();
                    return ['viewer' => $request->user()];
                }
            }
            PHP, enforceLayers: true);

        self::assertSame(
            ['resource-business-operation', 'resource-business-operation', 'raw-eloquent-response'],
            array_column($findings, 'rule'),
        );
    }

    public function test_controller_boundaries_reject_direct_database_storage_and_mail_calls(): void
    {
        $check = new BackendArchitecture(['App\Models\Users\User' => []]);
        $findings = $check->inspectLayerBoundary('app/Http/Controllers/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use App\Models\Users\User as Account;
            use Illuminate\Support\Facades\DB as Database;
            use Illuminate\Support\Facades\Storage as Documents;
            use Illuminate\Support\Facades\Mail;
            class Example {
                public function index(Account $account, Queries $queries) {
                    $queries->forAccount($account);
                    $account->delete();
                    Documents::disk('local')->download('document');
                    Mail::to($account);
                    Database::table('users')->count();
                    return Account::query()->paginate();
                }
            }
            PHP);

        self::assertSame(array_fill(0, 5, 'controller-business-operation'), array_column($findings, 'rule'));
    }

    public function test_actions_reject_http_transport_but_allow_validated_data_models_and_files(): void
    {
        $findings = (new BackendArchitecture)->inspectLayerBoundary('app/Actions/Example.php', <<<'PHP'
            <?php
            namespace Fixture;
            use Illuminate\Http\Request as Input;
            use Illuminate\Http\UploadedFile;
            use App\Http\Requests\CandidateRequest;
            use App\Models\Users\User;
            class Example {
                public function valid(User $user, array $data, ?UploadedFile $file): array { return $data; }
                public function request(Input|CandidateRequest $input): array { return []; }
                public function response(): \Symfony\Component\HttpFoundation\Response { return response()->noContent(); }
                public function redirect() { return redirect('/'); }
            }
            PHP);

        self::assertSame(array_fill(0, 5, 'action-http-transport'), array_column($findings, 'rule'));
    }

    public function test_collections_remain_checked_after_moving_the_query_out_of_a_controller(): void
    {
        $check = new BackendArchitecture;
        $source = <<<'PHP'
            <?php
            namespace Fixture;
            use Illuminate\Support\Facades\DB;
            class Lookup {
                public function published() { return DB::table('references')->get(); }
                public function internal() { return DB::table('references')->get(); }
            }
            PHP;
        $path = 'app/Queries/Example/Lookup.php';
        self::assertSame(['unbounded-api-collection'], array_column($check->inspectCollectionSources($path, $source, ['published']), 'rule'));
        self::assertSame([], $check->inspectCollectionSources($path, str_replace('->get();', '->limit(40)->get();', $source), ['published']));
    }
}
