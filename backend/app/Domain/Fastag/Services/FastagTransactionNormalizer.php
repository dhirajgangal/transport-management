<?php

namespace App\Domain\Fastag\Services;

use App\Domain\Shared\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Normalize statement/API rows into canonical transaction types and amounts.
 * Estimated tolls must never be treated as actual bank deductions.
 */
final class FastagTransactionNormalizer
{
    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeRow(array $row, string $timezone = 'Asia/Kolkata'): array
    {
        $type = $this->normalizeType((string) ($row['transaction_type'] ?? $row['type'] ?? 'unknown'));
        $amount = $this->normalizeAmount($row);
        $reg = isset($row['vehicle_registration']) ? $this->normalizeRegistration((string) $row['vehicle_registration']) : null;

        return [
            'transaction_type' => $type,
            'amount' => $amount['amount'],
            'debit_credit' => $amount['debit_credit'],
            'currency' => strtoupper((string) ($row['currency'] ?? 'INR')),
            'transaction_at' => $this->normalizeDateTime($row['transaction_at'] ?? $row['date'] ?? null, $timezone),
            'provider_posted_at' => $this->normalizeDateTime($row['provider_posted_at'] ?? null, $timezone),
            'external_transaction_id' => $this->nullIfBlank($row['external_transaction_id'] ?? null),
            'external_tag_id' => $this->nullIfBlank($row['external_tag_id'] ?? null),
            'vehicle_registration_raw' => $this->nullIfBlank($row['vehicle_registration'] ?? null),
            'vehicle_registration_normalized' => $reg,
            'plaza_id' => $this->nullIfBlank($row['plaza_id'] ?? null),
            'plaza_name' => $this->nullIfBlank($row['plaza_name'] ?? null),
            'original_reference' => $this->nullIfBlank($row['original_reference'] ?? null),
            'provider_status' => $this->nullIfBlank($row['status'] ?? 'posted') ?? 'posted',
            'source_evidence_ref' => $this->nullIfBlank($row['source_evidence_ref'] ?? null),
            'provider_account_ref' => $this->nullIfBlank($row['provider_account_ref'] ?? null),
        ];
    }

    public function normalizeType(string $raw): string
    {
        $v = mb_strtolower(trim($raw));
        $map = [
            'toll' => 'toll',
            'toll debit' => 'toll',
            'debit' => 'toll',
            'recharge' => 'recharge',
            'topup' => 'recharge',
            'top-up' => 'recharge',
            'credit' => 'recharge',
            'refund' => 'refund',
            'reversal' => 'reversal',
            'reversed' => 'reversal',
            'adjustment' => 'adjustment',
            'unknown' => 'unknown',
        ];

        return $map[$v] ?? (in_array($v, ['toll', 'recharge', 'refund', 'reversal', 'adjustment'], true) ? $v : 'unknown');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{amount: string, debit_credit: string|null}
     */
    public function normalizeAmount(array $row): array
    {
        if (isset($row['debit']) || isset($row['credit'])) {
            $debit = $this->parseMoney($row['debit'] ?? null);
            $credit = $this->parseMoney($row['credit'] ?? null);
            if ($debit !== null && Money::compare($debit, '0.00') > 0) {
                return ['amount' => Money::normalize($debit), 'debit_credit' => 'debit'];
            }
            if ($credit !== null && Money::compare($credit, '0.00') > 0) {
                return ['amount' => Money::normalize($credit), 'debit_credit' => 'credit'];
            }
        }

        $raw = $row['amount'] ?? null;
        if ($raw === null || $raw === '') {
            return ['amount' => '0.00', 'debit_credit' => null];
        }
        $signed = $this->parseSignedMoney((string) $raw);
        $abs = Money::abs($signed);
        $dc = Money::compare($signed, '0.00') < 0 ? 'debit' : (Money::compare($signed, '0.00') > 0 ? 'credit' : null);

        // Convention: tolls often appear as positive debit amounts in statements
        if (($row['transaction_type'] ?? '') === '' && $dc === null && Money::compare($abs, '0.00') > 0) {
            $dc = 'debit';
        }

        return ['amount' => Money::normalize($abs), 'debit_credit' => $dc];
    }

    public function normalizeRegistration(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }
        // Exact normalization only — never suffix-only matching (B-10 / ADR-030).
        $compact = strtoupper(preg_replace('/[\s\-]+/', '', trim($raw)) ?? '');

        return $compact === '' ? null : $compact;
    }

    public function normalizeDateTime(mixed $value, string $timezone): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if (is_numeric($value)) {
                // Excel serial date
                $unix = ((float) $value - 25569) * 86400;

                return CarbonImmutable::createFromTimestampUTC((int) $unix)
                    ->setTimezone($timezone)
                    ->toIso8601String();
            }

            return CarbonImmutable::parse((string) $value, $timezone)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseMoney(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $s = preg_replace('/[^\d.\-]/', '', str_replace(',', '', (string) $raw)) ?? '';
        if ($s === '' || $s === '-' || $s === '.') {
            return null;
        }

        return Money::normalize($s);
    }

    private function parseSignedMoney(string $raw): string
    {
        $negative = str_contains($raw, '(') || str_starts_with(trim($raw), '-');
        $s = preg_replace('/[^\d.]/', '', str_replace(',', '', $raw)) ?? '0';
        $n = Money::normalize($s === '' ? '0' : $s);

        return $negative ? Money::negate($n) : $n;
    }

    private function nullIfBlank(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }
}
