<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Audit\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class VerifyCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_retrying_verification_preserves_the_original_decision_and_audit(): void
    {
        $company = $this->employer()->company;
        $url = "/api/v1/admin/companies/{$company->id}";
        Sanctum::actingAs($this->admin());

        $this->patchJson($url, ['action' => 'verify'])->assertOk();
        $verifiedAt = $company->fresh()->verified_at;
        $this->travel(10)->seconds();
        $this->patchJson($url, ['action' => 'verify'])->assertOk();

        $this->assertEquals($verifiedAt, $company->fresh()->verified_at);
        $this->assertSame(1, AuditLog::query()->where('action', 'company.verify')->count());
    }
}
