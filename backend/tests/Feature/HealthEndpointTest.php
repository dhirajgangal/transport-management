<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_ok_when_database_is_connected(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.service', 'TransportPro API')
            ->assertJsonPath('data.version', 'v1')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.database.connected', true)
            ->assertJsonPath('data.database.database', 'transportpro_testing');
    }

    public function test_laravel_up_health_route_is_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
