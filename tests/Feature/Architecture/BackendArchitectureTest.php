<?php

namespace Tests\Feature\Architecture;

use JobBoard\Architecture\BackendArchitecture;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/architecture/backend.php';

final class BackendArchitectureTest extends TestCase
{
    private const CONTROLLER = 'app/Http/Controllers/Api/HiringController.php';

    private const RESOURCE = 'app/Http/Resources/HiringResource.php';

    public function test_it_flags_raw_models_builders_pages_and_unbounded_queries_at_serialization(): void
    {
        $findings = $this->check(self::CONTROLLER, <<<'PHP'
            <?php
            namespace Fixture;
            use App\Models\Users\User as Candidate;
            use Illuminate\Http\Request;
            use Illuminate\Support\Facades\DB as Database;

            class HiringController
            {
                public function direct(Candidate $candidate) { return $candidate; }
                public function authenticated(Request $request) { return response()->json(['candidate' => $request->user()]); }
                public function builder() { return Candidate::where('active', true); }
                public function page() { return new \Illuminate\Http\JsonResponse(Candidate::paginate(20)); }
                public function catalog()
                {
                    $rows = Candidate::where('active', true)->get();
                    return response()->json(['candidates' => CandidateResource::collection($rows)]);
                }
                public function projections()
                {
                    $rows = Database::table('users')->orderBy('id')->get()->map(fn ($row) => ['id' => $row->id]);
                    return response()->json(['rows' => $rows]);
                }
                public function arrayCopy(Candidate $candidate) { return response()->json($candidate->toArray()); }
                public function aliased(Candidate $candidate) {
                    $body = ['candidate' => $candidate];
                    $candidate = 17;
                    $response = response()->json($body);
                    return $response;
                }
                public function queryBuilder() { return Database::table('users'); }
                public function assignedResource() {
                    $payload = CandidateResource::collection(Candidate::all());
                    return $payload;
                }
            }
            PHP);

        self::assertSame([
            ['direct', 'raw-eloquent-response'],
            ['authenticated', 'raw-eloquent-response'],
            ['builder', 'raw-eloquent-response'],
            ['page', 'raw-eloquent-response'],
            ['catalog', 'unbounded-api-collection'],
            ['projections', 'unbounded-api-collection'],
            ['arrayCopy', 'raw-eloquent-response'],
            ['aliased', 'raw-eloquent-response'],
            ['queryBuilder', 'raw-query-builder-response'],
            ['assignedResource', 'unbounded-api-collection'],
        ], array_map(fn (array $finding): array => [substr(strrchr($finding['scope'], ':'), 1), $finding['rule']], $findings));
    }

    public function test_it_allows_resource_wrappers_explicit_bounds_and_application_services(): void
    {
        $source = <<<'PHP'
            <?php
            namespace Fixture;
            use App\Models\Users\User;
            use App\Http\Requests\HiringRequest;
            use Illuminate\Support\Facades\DB;

            class HiringController
            {
                public function withRequest(HiringRequest $request) {
                    $input = $request->validated();
                    $user = DB::transaction(function () use ($input) { return User::create($input); });
                    return new CandidateResource($user);
                }
                public function indexed() { return CandidateResource::collection(User::orderBy('id')->paginate(20)); }
                public function narrow() {
                    $rows = User::limit(10)->get()->map(fn (User $u) => ['id' => $u->id]);
                    return response()->json(['data' => $rows]);
                }
                public function boundedReference() { return response()->json(DB::table('references')->limit(20)->pluck('name')); }
                public function boundedInPlace() {
                    $query = User::query();
                    $query->orderBy('id')->limit(10);
                    return CandidateResource::collection($query->get());
                }
                public function projected(User $user) { return response()->json($user->only(['id', 'name'])); }
                public function selectedAttribute(User $user) { return response()->json($user->getRawOriginal('name')); }
                public function service(ApplicationService $service) { return response()->json($service->summarize()); }
                private function model() { return User::first(); }
            }
            PHP;

        self::assertSame([], $this->check(self::CONTROLLER, $source));
    }

    public function test_controller_validators_and_resource_operations_are_enforced(): void
    {
        $controller = <<<'PHP'
            <?php
            use Illuminate\Http\Request;
            use Illuminate\Support\Facades\Validator as InputValidator;
            class HiringController
            {
                public function store(Request $input) {
                    $input->validate(['name' => 'required']);
                    request()->validate(['email' => 'required']);
                    return InputValidator::make([], [])->validate();
                }
            }
            PHP;
        $resource = <<<'PHP'
            <?php
            use Illuminate\Support\Facades\DB as Database;
            use App\Models\Users\User;
            use Illuminate\Http\Request;
            class HiringResource
            {
                public function toArray(Request $request) {
                    $request->validate([]);
                    $records = Database::table('users')->limit(10)->get();
                    $count = User::where('active', true)->count();
                    $total = User::count();
                    $this->resource->save();
                    $this->resource->is_active = true;
                    $this->resource->load('events');
                    return ['name' => $this->name, 'user' => $this->whenLoaded('user'), 'count' => $count];
                }
            }
            PHP;

        self::assertSame(array_fill(0, 3, 'inline-controller-validation'), array_column($this->check(self::CONTROLLER, $controller), 'rule'));
        self::assertSame(array_fill(0, 7, 'resource-business-operation'), array_column($this->check(self::RESOURCE, $resource), 'rule'));
    }

    public function test_resource_projection_can_initialize_its_own_display_options(): void
    {
        $source = <<<'PHP'
            <?php
            use Illuminate\Http\Request;
            use Illuminate\Http\Resources\Json\JsonResource;
            class HiringResource extends JsonResource
            {
                private string $nameKey;

                public function __construct($resource, string $locale)
                {
                    parent::__construct($resource);
                    $this->nameKey = $locale === 'en' ? 'name' : 'translated_name';
                }

                public function toArray(Request $request): array
                {
                    return ['name' => $this->resource->getAttribute($this->nameKey), 'team' => $this->whenLoaded('team')];
                }
            }
            PHP;

        self::assertSame([], $this->check(self::RESOURCE, $source));
    }

    public function test_line_shifts_are_stable_but_changed_new_and_stale_debt_fail_comparison(): void
    {
        $source = '<?php class HiringController { public function actor(\App\Models\Users\User $user) { return $user; } }';
        $original = $this->check(self::CONTROLLER, $source);
        $shifted = $this->check(self::CONTROLLER, str_replace('<?php ', "<?php\n\n", $source));
        self::assertNotSame($original[0]['line'], $shifted[0]['line']);
        self::assertSame($original[0]['digest'], $shifted[0]['digest']);

        $reviewed = BackendArchitecture::inventory($original);
        $matched = BackendArchitecture::compare($shifted, $reviewed);
        self::assertCount(1, $matched['reviewed']);
        self::assertSame([], $matched['new']);
        self::assertSame([], $matched['stale']);

        $extra = BackendArchitecture::compare(array_merge($original, $shifted), $reviewed);
        self::assertCount(1, $extra['new']);
        self::assertSame([], $extra['stale']);

        $changed = $this->check(self::CONTROLLER, str_replace('return $user;', 'return new \App\Models\Users\User;', $source));
        $different = BackendArchitecture::compare($changed, $reviewed);
        self::assertCount(1, $different['new']);
        self::assertCount(1, $different['stale']);

        $moved = BackendArchitecture::compare($this->check('app/Http/Controllers/Api/OtherController.php', $source), $reviewed);
        self::assertCount(1, $moved['new']);
        self::assertCount(1, $moved['stale']);
        self::assertCount(1, BackendArchitecture::compare([], $reviewed)['stale']);
    }

    public function test_a_changed_query_behind_a_variable_changes_the_fingerprint(): void
    {
        $source = <<<'PHP'
            <?php
            use Illuminate\Support\Facades\DB;
            class HiringController
            {
                public function index()
                {
                    $query = DB::table('candidates');
                    $rows = $query->get();
                    return response()->json(['data' => $rows->map(fn ($row) => $row->id)]);
                }
            }
            PHP;
        $old = $this->check(self::CONTROLLER, $source);
        $new = $this->check(self::CONTROLLER, str_replace("'candidates'", "'companies'", $source));
        self::assertSame('unbounded-api-collection', $old[0]['rule']);
        self::assertSame('unbounded-api-collection', $new[0]['rule']);
        self::assertNotSame($old[0]['digest'], $new[0]['digest']);
    }

    private function check(string $file, string $source): array
    {
        return (new BackendArchitecture(['App\Models\Users\User' => []]))->inspect($file, $source);
    }
}
