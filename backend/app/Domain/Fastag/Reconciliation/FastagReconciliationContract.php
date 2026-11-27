<?php

namespace App\Domain\Fastag\Reconciliation;

/**
 * Phase 6.2B reconciliation contract.
 *
 * Statement/API transactions match against:
 * - individual manual toll transactions
 * - trip-wise aggregate toll entries
 * - daily aggregate toll entries
 * - existing direct online toll payments
 *
 * Equal amounts alone must NOT auto-match. Ambiguous matches stay review_required.
 * Example: manual trip aggregate 1360 absorbs 350+420+280+310 without another 1360 expense.
 * Automatic financial posting remains disabled by default.
 */
final class FastagReconciliationContract
{
    public const STATUS_UNMATCHED = 'unmatched';

    public const STATUS_MATCH_SUGGESTED = 'match_suggested';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_PARTIALLY_MATCHED = 'partially_matched';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_CONFLICT = 'conflict';

    public const STATUS_REVIEW_REQUIRED = 'review_required';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'auto_reconcile_enabled' => false,
            'auto_post_journals_default' => false,
            'phase' => '6.2B',
            'equal_amount_alone_insufficient' => true,
            'gps_proximity_proves_deduction' => false,
            'aggregate_many_to_one_supported' => true,
            'difference_requires_review' => true,
            'preserve_original_journal' => true,
            'match_targets' => [
                'manual_individual_toll',
                'trip_aggregate_toll',
                'daily_aggregate_toll',
                'online_toll_payment',
            ],
            'statuses' => [
                self::STATUS_UNMATCHED,
                self::STATUS_MATCH_SUGGESTED,
                self::STATUS_MATCHED,
                self::STATUS_PARTIALLY_MATCHED,
                self::STATUS_DUPLICATE,
                self::STATUS_CONFLICT,
                self::STATUS_REVIEW_REQUIRED,
                self::STATUS_PENDING_REVIEW,
            ],
            'link_table' => 'fastag_reconciliation_links',
            'allocation_table' => 'fastag_reconciliation_allocations',
            'staging_table' => 'fastag_staged_transactions',
        ];
    }
}
