<?php

namespace Tests\Feature;

use App\Http\Requests\Jobs\StoreJobRequest;
use App\Http\Requests\Jobs\UpdateJobRequest;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class JobRequestsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function requestFor(string $class, ?User $user): FormRequest
    {
        $request = new $class;
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function errors(FormRequest $request, array $data): array
    {
        $validator = Validator::make($data, $request->rules());
        $validator->after($request->after());

        return $validator->errors()->keys();
    }

    public function test_store_request_authorizes_employers_only_and_is_null_safe(): void
    {
        $this->assertTrue($this->requestFor(StoreJobRequest::class, User::factory()->employer()->make())->authorize());
        $this->assertFalse($this->requestFor(StoreJobRequest::class, User::factory()->seeker()->make())->authorize());
        $this->assertFalse($this->requestFor(StoreJobRequest::class, null)->authorize());
    }

    public function test_update_request_authorizes_employers_only_and_is_null_safe(): void
    {
        $this->assertTrue($this->requestFor(UpdateJobRequest::class, User::factory()->employer()->make())->authorize());
        $this->assertFalse($this->requestFor(UpdateJobRequest::class, User::factory()->seeker()->make())->authorize());
        $this->assertFalse($this->requestFor(UpdateJobRequest::class, null)->authorize());
    }

    public function test_store_request_rules(): void
    {
        $request = $this->requestFor(StoreJobRequest::class, null);
        $category = Category::factory()->create();
        $type = JobType::factory()->create();
        $skill = Skill::factory()->create();
        $valid = [
            'title' => 'Dev',
            'company_name' => 'Acme',
            'description' => 'Text',
            'location' => 'Remote',
            'salary_range' => null,
            'category_id' => $category->id,
            'job_type_id' => $type->id,
            'skills' => [$skill->id],
        ];

        $this->assertArrayNotHasKey('slug', $request->rules());
        $this->assertSame([], $this->errors($request, $valid));
        $this->assertSame([], $this->errors($request, [...$valid, 'skills' => null]));
        $this->assertEqualsCanonicalizing(
            ['title', 'company_name', 'description', 'location', 'category_id', 'job_type_id'],
            $this->errors($request, []),
        );
        $this->assertEqualsCanonicalizing(
            ['category_id', 'job_type_id', 'skills.0', 'skills.1', 'skills.2', 'salary_range'],
            $this->errors($request, [...$valid, 'category_id' => 999, 'job_type_id' => 'x', 'skills' => [999, $skill->id, $skill->id], 'salary_range' => str_repeat('x', 256)]),
        );
    }

    public function test_update_request_rules_make_every_field_optional(): void
    {
        $request = $this->requestFor(UpdateJobRequest::class, null);
        $skill = Skill::factory()->create();

        $this->assertSame([], $this->errors($request, []));
        $this->assertSame([], $this->errors($request, ['status' => 'closed', 'skills' => [$skill->id], 'salary_range' => null]));
        $this->assertSame([], $this->errors($request, ['skills' => []]));
        $this->assertEqualsCanonicalizing(
            ['title', 'description', 'location', 'status', 'category_id', 'job_type_id', 'skills.0'],
            $this->errors($request, ['title' => '', 'description' => '', 'location' => '', 'status' => 'archived', 'category_id' => 999, 'job_type_id' => 999, 'skills' => [999]]),
        );
        $this->assertArrayNotHasKey('slug', $request->rules());
        $this->assertArrayNotHasKey('company_name', $request->rules());
    }

    public function test_structured_salary_rejects_an_unknown_currency_and_preserves_legacy_display_currency(): void
    {
        $request = $this->requestFor(UpdateJobRequest::class, null);

        $this->assertSame([], $this->errors($request, ['currency' => 'TBD']));
        $this->assertSame([], $this->errors($request, ['matching_requirements' => ['salary_currency' => 'jpy']]));
        $this->assertSame(
            ['matching_requirements.salary_currency'],
            $this->errors($request, ['matching_requirements' => ['salary_currency' => 'ZZZ']]),
        );
    }
}
