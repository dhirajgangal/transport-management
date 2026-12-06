<?php

namespace Tests\Feature\Auth;

use App\Domain\Platform\Services\PlatformMfaRequirement;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlatformMfaPolicyTest extends TestCase
{
    /** @return array<string, array{0: string, 1: bool, 2: bool}> environment, flag, expected enforced */
    public static function matrix(): array
    {
        return [
            'local opt-out' => ['local', false, false],
            'local default' => ['local', true, true],
            'staging opt-out' => ['staging', false, false],
            'staging default' => ['staging', true, true],
            'production ignores opt-out' => ['production', false, true],
            'production default' => ['production', true, true],
            'testing ignores opt-out' => ['testing', false, true],
            'unknown environment fails closed' => ['prod', false, true],
        ];
    }

    #[DataProvider('matrix')]
    public function test_policy_by_environment(string $environment, bool $flag, bool $expected): void
    {
        $this->app['env'] = $environment;
        config(['transport.platform_mfa_required' => $flag]);

        $this->assertSame($expected, (new PlatformMfaRequirement)->enforced());
    }

    public function test_flag_accepts_string_false(): void
    {
        $this->app['env'] = 'staging';
        config(['transport.platform_mfa_required' => 'false']);

        $this->assertFalse((new PlatformMfaRequirement)->enforced());
    }
}
