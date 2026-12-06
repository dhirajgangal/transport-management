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
            ->assertJsonMissingPath('data.environment')
            ->assertJsonMissingPath('data.database.database')
            ->assertJsonMissingPath('data.database.server_version')
            ->assertJsonMissingPath('data.database.driver');
    }

    public function test_laravel_up_health_route_is_available(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_cors_allows_only_the_super_admin_origin(): void
    {
        config(['cors.allowed_origins' => ['https://admin.example.test']]);

        $this->withHeaders(['Origin' => 'https://admin.example.test'])->getJson('/api/v1/health')
            ->assertHeader('Access-Control-Allow-Origin', 'https://admin.example.test');
    }

    public function test_cors_never_allows_other_origins(): void
    {
        config(['cors.allowed_origins' => ['https://admin.example.test']]);

        $response = $this->withHeaders(['Origin' => 'https://evil.example.test'])->getJson('/api/v1/health');

        // With one configured origin the header names that origin, so a browser on another origin is refused.
        $this->assertNotSame('https://evil.example.test', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $response->headers->get('Access-Control-Allow-Origin'));
    }
}
