<?php

namespace App\Domain\Fastag\Contracts;

use App\Domain\Fastag\Dto\NormalizedFastagTransaction;
use App\Domain\Fastag\Models\FastagConnection;

/**
 * Provider-independent FASTag adapter. Live bank APIs stay disabled until official access.
 */
interface FastagProviderAdapter
{
    public function providerCode(): string;

    /**
     * @return array<string, mixed>
     */
    public function capabilities(): array;

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{ok: bool, message: string, capabilities: array<string, mixed>}
     */
    public function verifyConnection(FastagConnection $connection, array $credentials = []): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function discoverAccounts(FastagConnection $connection): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function discoverVehicleMappings(FastagConnection $connection): array;

    /**
     * @param  array<string, mixed>  $query
     * @return array{transactions: list<NormalizedFastagTransaction>, next_cursor: string|null}
     */
    public function retrieveTransactions(FastagConnection $connection, array $query = []): array;

    /**
     * @return array{balance: string|null, as_of: string|null, supported: bool}
     */
    public function retrieveBalance(FastagConnection $connection, ?string $providerAccountRef = null): array;
}
