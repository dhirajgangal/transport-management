<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class NoDebugOutsideLocalTest extends TestCase
{
    public function test_staging_never_exposes_stack_traces_even_if_debug_is_enabled(): void
    {
        $this->app->detectEnvironment(fn () => 'staging');
        config(['app.debug' => true]);
        (new AppServiceProvider($this->app))->boot();

        $this->assertFalse(config('app.debug'));

        $response = $this->getJson('/api/v1/definitely-not-a-route');
        $response->assertNotFound();
        $this->assertArrayNotHasKey('trace', $response->json());
        $this->assertArrayNotHasKey('file', $response->json());
    }
}
