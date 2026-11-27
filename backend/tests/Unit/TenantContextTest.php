<?php

namespace Tests\Unit;

use App\Domain\Tenancy\Services\TenantContext;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    #[Test]
    public function it_stores_and_clears_company_context(): void
    {
        $context = app(TenantContext::class);

        $this->assertFalse($context->hasCompany());

        $context->set(10, 22, 'owner');

        $this->assertTrue($context->hasCompany());
        $this->assertSame(10, $context->companyId());
        $this->assertSame(22, $context->membershipId());
        $this->assertSame('owner', $context->role());

        $context->clear();

        $this->assertFalse($context->hasCompany());
        $this->assertNull($context->companyId());
    }
}
