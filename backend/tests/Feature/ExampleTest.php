<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_root_returns_api_pointer_json(): void
    {
        $this->getJson('/')
            ->assertOk()
            ->assertJsonPath('service', 'TransportPro API');
    }
}
