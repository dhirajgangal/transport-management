<?php

namespace App\Domain\Accounting\Services;

use App\Domain\Accounting\Exceptions\AccountingException;
use App\Domain\Accounting\Models\FinancialSourcePosting;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * One `client_uuid` is one financial intent, held by the unique source posting key (ADR-055, ADR-057).
 * Repeating it changes nothing, different terms are refused, and a cancelled key can never post.
 */
final class PostingIntent
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param  list<mixed>  $terms */
    public static function hash(array $terms): string
    {
        return hash('sha256', json_encode($terms, JSON_THROW_ON_ERROR));
    }

    /** True when this intent has already posted. Call inside the posting transaction. */
    public function posted(int $companyId, string $sourceType, string $clientUuid, string $purpose, string $hash): bool
    {
        $posting = $this->query($companyId, $sourceType, $clientUuid, $purpose)->lockForUpdate()->first();
        if ($posting === null) {
            return false;
        }
        if ($posting->status === FinancialSourcePosting::STATUS_CANCELLED) {
            throw self::cancelled();
        }
        if ($posting->payload_hash !== $hash) {
            throw new AccountingException('client_uuid was already used for a different request.', 'idempotency_conflict', 409);
        }

        return true;
    }

    /** Marks an intent as done when it moves no ledger balance, so it has no journal. */
    public function record(int $companyId, string $sourceType, string $clientUuid, string $purpose, string $hash): void
    {
        FinancialSourcePosting::query()->create([
            'company_id' => $companyId,
            'source_type' => $sourceType,
            'source_id' => $clientUuid,
            'purpose' => $purpose,
            'operation_key' => $clientUuid,
            'journal_entry_id' => null,
            'status' => 'posted',
            'payload_hash' => $hash,
        ]);
    }

    /** @return bool true when the key is now closed; false when it had already posted */
    public function cancel(int $companyId, string $sourceType, string $clientUuid, User $actor, string $purpose = 'post'): bool
    {
        try {
            DB::transaction(function () use ($companyId, $sourceType, $clientUuid, $actor, $purpose): void {
                $posting = FinancialSourcePosting::query()->create([
                    'company_id' => $companyId,
                    'source_type' => $sourceType,
                    'source_id' => $clientUuid,
                    'purpose' => $purpose,
                    'operation_key' => $clientUuid,
                    'journal_entry_id' => null,
                    'status' => FinancialSourcePosting::STATUS_CANCELLED,
                    'payload_hash' => null,
                ]);
                $this->auditLogger->log($sourceType.'.cancelled', $actor, $companyId, $posting, ['client_uuid' => $clientUuid]);
            });

            return true;
        } catch (UniqueConstraintViolationException) {
            return $this->isCancelled($companyId, $sourceType, $clientUuid, $purpose);
        }
    }

    public function isCancelled(int $companyId, string $sourceType, string $clientUuid, string $purpose = 'post'): bool
    {
        return $this->query($companyId, $sourceType, $clientUuid, $purpose)
            ->where('status', FinancialSourcePosting::STATUS_CANCELLED)
            ->exists();
    }

    public static function cancelled(): AccountingException
    {
        return new AccountingException('This entry was cancelled and cannot post.', 'posting_cancelled', 409);
    }

    /** @return Builder<FinancialSourcePosting> */
    private function query(int $companyId, string $sourceType, string $clientUuid, string $purpose)
    {
        return FinancialSourcePosting::query()
            ->where('company_id', $companyId)
            ->where('source_type', $sourceType)
            ->where('source_id', $clientUuid)
            ->where('purpose', $purpose);
    }
}
