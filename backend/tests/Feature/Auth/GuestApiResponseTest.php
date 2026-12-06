<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\TestCase;

final class GuestApiResponseTest extends TestCase
{
    public function test_guest_without_json_accept_header_gets_401_not_500(): void
    {
        $response = $this->call('GET', '/api/v1/trips', [], [], [], ['HTTP_ACCEPT' => '*/*']);

        $response->assertStatus(401);
        $this->assertStringNotContainsString('Route [login]', (string) $response->getContent());
    }
}
