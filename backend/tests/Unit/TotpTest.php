<?php

namespace Tests\Unit;

use App\Domain\Shared\Support\Totp;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TotpTest extends TestCase
{
    #[Test]
    public function it_generates_and_verifies_codes(): void
    {
        $secret = Totp::generateSecret();
        $code = Totp::at($secret, (int) floor(time() / 30));

        $this->assertTrue(Totp::verify($secret, $code));
        $this->assertFalse(Totp::verify($secret, '000000'));
    }
}
