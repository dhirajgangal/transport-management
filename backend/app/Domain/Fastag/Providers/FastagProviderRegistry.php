<?php

namespace App\Domain\Fastag\Providers;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Fastag\Contracts\FastagProviderAdapter;
use App\Domain\Fastag\Models\FastagProvider;

final class FastagProviderRegistry
{
    /** @var array<string, class-string<FastagProviderAdapter>> */
    private array $adapters = [
        'test' => TestFastagProvider::class,
    ];

    public function adapterFor(string $providerCode): FastagProviderAdapter
    {
        $class = $this->adapters[$providerCode] ?? null;
        if ($class === null) {
            throw new AccountingException(
                'Live bank FASTag adapters are not enabled. Use manual entry or the synthetic test provider.',
                'fastag_provider_adapter_unavailable',
                422,
            );
        }

        return app($class);
    }

    public function assertCatalogAllowsConnection(FastagProvider $provider): void
    {
        if ($provider->status === 'disabled') {
            throw new AccountingException('Provider is disabled.', 'fastag_provider_disabled', 422);
        }

        // Only synthetic test adapter is connectable in Phase 6.2A.
        if ($provider->code === 'test') {
            return;
        }

        throw new AccountingException(
            'Official live bank API access is not available for this provider. Manual FASTag accounting remains available without a connection.',
            'fastag_live_api_disabled',
            422,
        );
    }
}
