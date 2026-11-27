<?php

namespace Tests\Unit;

use App\Domain\Tenancy\Services\TenantContext;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_tenant_context_is_registered_in_the_container(): void
    {
        $this->assertInstanceOf(TenantContext::class, app(TenantContext::class));
    }
}
