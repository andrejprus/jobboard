<?php

namespace Tests\Feature\EnumModernization;

use App\Enums\Resumes\ResumeTemplate;
use App\Enums\Resumes\ResumeVisibility;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ResumeEnumTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_visibility_is_typed_in_storage_and_canonical_at_the_http_boundary(): void
    {
        $user = $this->seeker();
        $resume = Resume::factory()->for($user, 'owner')->create(['visibility' => 'shared']);

        $this->assertSame(ResumeVisibility::LegacyShared, $resume->fresh()->visibility);
        $this->assertSame('shared', DB::table('candidate_resumes')->where('id', $resume->id)->value('visibility'));

        $url = '/api/v1/candidate/resumes/'.$resume->id;
        $this->actingAs($user)->patchJson($url, ['title' => 'Updated title'])
            ->assertOk()->assertJsonPath('data.visibility', 'discoverable');
        $this->patchJson($url, ['visibility' => 'applications'])
            ->assertOk()->assertJsonPath('data.visibility', 'applications_only');
        $this->assertSame('applications_only', $resume->fresh()->getRawOriginal('visibility'));
        $this->patchJson($url, ['visibility' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('visibility');
    }

    public function test_optional_template_distinguishes_uploads_from_built_resumes(): void
    {
        $version = ResumeVersion::factory()->create(['template' => null]);
        $this->assertNull($version->fresh()->template);
        $version->update(['template' => ResumeTemplate::Classic]);
        $this->assertSame(ResumeTemplate::Classic, $version->fresh()->template);
        $this->assertSame('classic', $version->fresh()->toArray()['template']);
    }
}
