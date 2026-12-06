<?php

namespace App\Domain\Fastag\Providers;

use App\Domain\Fastag\Contracts\FastagProviderAdapter;
use App\Domain\Fastag\Dto\NormalizedFastagTransaction;
use App\Domain\Fastag\Models\FastagConnection;
use App\Support\BusinessDate;

/**
 * Synthetic adapter for tests. Never creates journals. Not a live bank integration.
 * Supports cursor pagination with stable external IDs for sync engine tests.
 */
final class TestFastagProvider implements FastagProviderAdapter
{
    /** @var list<array<string, mixed>> */
    private static array $catalog = [
        ['id' => 'SYN-TXN-001', 'amount' => '350.00', 'plaza' => 'Synthetic Plaza A', 'plaza_id' => 'PLZ-1', 'type' => 'toll', 'hours' => 5],
        ['id' => 'SYN-TXN-002', 'amount' => '420.00', 'plaza' => 'Synthetic Plaza B', 'plaza_id' => 'PLZ-2', 'type' => 'toll', 'hours' => 4],
        ['id' => 'SYN-TXN-003', 'amount' => '280.00', 'plaza' => 'Synthetic Plaza C', 'plaza_id' => 'PLZ-3', 'type' => 'toll', 'hours' => 3],
        ['id' => 'SYN-TXN-004', 'amount' => '310.00', 'plaza' => 'Synthetic Plaza D', 'plaza_id' => 'PLZ-4', 'type' => 'toll', 'hours' => 2],
        ['id' => 'SYN-TXN-005', 'amount' => '1000.00', 'plaza' => null, 'plaza_id' => null, 'type' => 'recharge', 'hours' => 1],
        ['id' => 'SYN-TXN-006', 'amount' => '350.00', 'plaza' => 'Synthetic Plaza E', 'plaza_id' => 'PLZ-5', 'type' => 'toll', 'hours' => 0], // legitimate identical amount
    ];

    public function providerCode(): string
    {
        return 'test';
    }

    public function capabilities(): array
    {
        return [
            'verify_connection' => true,
            'discover_accounts' => true,
            'discover_mappings' => true,
            'retrieve_transactions' => true,
            'retrieve_balance' => true,
            'pagination' => true,
            'live_bank_api' => false,
            'auto_journal' => false,
        ];
    }

    public function verifyConnection(FastagConnection $connection, array $credentials = []): array
    {
        if (($credentials['api_key'] ?? null) === 'invalid') {
            return [
                'ok' => false,
                'message' => 'Synthetic credential rejected.',
                'capabilities' => $this->capabilities(),
            ];
        }

        return [
            'ok' => true,
            'message' => 'Synthetic connection verified.',
            'capabilities' => $this->capabilities(),
        ];
    }

    public function discoverAccounts(FastagConnection $connection): array
    {
        return [
            [
                'provider_account_ref' => 'TEST-WALLET-001',
                'name' => 'Synthetic shared wallet',
                'masked_tag_id' => '****1234',
                'wallet_scope' => 'shared',
            ],
            [
                'provider_account_ref' => 'TEST-WALLET-002',
                'name' => 'Synthetic vehicle wallet',
                'masked_tag_id' => '****5678',
                'wallet_scope' => 'individual',
            ],
        ];
    }

    public function discoverVehicleMappings(FastagConnection $connection): array
    {
        return [
            [
                'provider_account_ref' => 'TEST-WALLET-002',
                'external_tag_id' => 'TAG-SYN-5678',
                'vehicle_registration' => null,
                'effective_from' => BusinessDate::today(),
            ],
        ];
    }

    public function retrieveTransactions(FastagConnection $connection, array $query = []): array
    {
        $pageSize = max(1, min(50, (int) ($query['page_size'] ?? 2)));
        $cursor = isset($query['cursor']) && is_string($query['cursor']) && $query['cursor'] !== ''
            ? (int) $query['cursor']
            : 0;
        $slice = array_slice(self::$catalog, $cursor, $pageSize);
        $txns = [];
        foreach ($slice as $i => $row) {
            $txns[] = new NormalizedFastagTransaction(
                providerCode: $this->providerCode(),
                providerAccountRef: 'TEST-WALLET-001',
                externalTransactionId: $row['id'],
                externalTagId: 'TAG-SYN-1234',
                vehicleRegistration: null,
                plazaId: $row['plaza_id'],
                plazaName: $row['plaza'],
                transactionType: $row['type'],
                amount: $row['amount'],
                currency: 'INR',
                transactionAt: now()->subHours((int) $row['hours'])->toIso8601String(),
                providerPostedAt: now()->subHours(max(0, (int) $row['hours'] - 1))->toIso8601String(),
                originalReference: 'SYN-REF-'.$row['id'],
                status: 'posted',
                sourceEvidenceRef: 'test://evidence/'.$row['id'],
            );
        }
        $next = $cursor + count($slice);
        $nextCursor = $next < count(self::$catalog) ? (string) $next : null;

        return [
            'transactions' => $txns,
            'next_cursor' => $nextCursor,
        ];
    }

    public function retrieveBalance(FastagConnection $connection, ?string $providerAccountRef = null): array
    {
        return [
            'balance' => '12500.00',
            'as_of' => now()->toIso8601String(),
            'supported' => true,
        ];
    }
}
