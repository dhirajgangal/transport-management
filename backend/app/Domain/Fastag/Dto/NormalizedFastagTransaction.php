<?php

namespace App\Domain\Fastag\Dto;

/**
 * Provider-normalized transaction. Retrieval must not auto-post journals (Phase 6.2A).
 */
final class NormalizedFastagTransaction
{
    public function __construct(
        public readonly string $providerCode,
        public readonly ?string $providerAccountRef,
        public readonly string $externalTransactionId,
        public readonly ?string $externalTagId,
        public readonly ?string $vehicleRegistration,
        public readonly ?string $plazaId,
        public readonly ?string $plazaName,
        public readonly string $transactionType,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $transactionAt,
        public readonly ?string $providerPostedAt,
        public readonly ?string $originalReference,
        public readonly string $status,
        public readonly ?string $sourceEvidenceRef,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider_code' => $this->providerCode,
            'provider_account_ref' => $this->providerAccountRef,
            'external_transaction_id' => $this->externalTransactionId,
            'external_tag_id' => $this->externalTagId,
            'vehicle_registration' => $this->vehicleRegistration,
            'plaza_id' => $this->plazaId,
            'plaza_name' => $this->plazaName,
            'transaction_type' => $this->transactionType,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'transaction_at' => $this->transactionAt,
            'provider_posted_at' => $this->providerPostedAt,
            'original_reference' => $this->originalReference,
            'status' => $this->status,
            'source_evidence_ref' => $this->sourceEvidenceRef,
        ];
    }
}
