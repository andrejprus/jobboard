<?php

namespace Tests\Feature\ApiResources;

use App\Models\SystemHealth\ApiRequestMetric;
use App\Models\SystemHealth\FailedJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_serializes_instants_and_excludes_queue_payloads(): void
    {
        ApiRequestMetric::query()->insert([
            'hour' => '2025-01-02 12:00:00', 'route' => 'api/example', 'status' => 500, 'requests' => 3,
        ]);
        FailedJob::query()->insert([
            'uuid' => 'fixture', 'connection' => 'sync', 'queue' => 'default',
            'payload' => 'private input', 'exception' => 'private error', 'failed_at' => '2025-01-02 12:05:06',
        ]);

        Sanctum::actingAs($this->admin('technical'));
        $this->getJson('/api/v1/admin/monitoring?period=all')->assertOk()
            ->assertJsonPath('data.api.errors.0.hour', '2025-01-02T12:00:00+00:00')
            ->assertJsonPath('data.queue_failures.0.failed_at', '2025-01-02T12:05:06+00:00')
            ->assertJsonMissingPath('data.queue_failures.0.payload')
            ->assertJsonMissingPath('data.queue_failures.0.exception');
    }

    public function test_dashboard_supplies_month_keys_and_excludes_technical_data_from_analysts(): void
    {
        Sanctum::actingAs($this->admin('analyst'));
        $this->getJson('/api/v1/admin/dashboard', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonMissingPath('data.technical')
            ->assertJsonCount(6, 'data.registration_trend')
            ->assertJsonPath('data.registration_trend.5.label', now()->startOfMonth()->toDateString());
    }
}
