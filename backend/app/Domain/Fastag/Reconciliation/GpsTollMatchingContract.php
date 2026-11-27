<?php

namespace App\Domain\Fastag\Reconciliation;

/**
 * Future GPS↔toll matching inputs (Phase 6.2B+). Not implemented in 6.2A.
 */
final class GpsTollMatchingContract
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'auto_match_enabled' => false,
            'required_inputs' => [
                'verified_vehicle_tag_mapping',
                'toll_transaction_timestamp',
                'optional_parent_trip_reference',
                'authorized_gps_history',
                'toll_plaza_details',
            ],
            'gps_proximity_proves_deduction' => false,
            'estimated_toll_not_actual_deduction' => true,
            'registration_suffix_match_forbidden' => true,
        ];
    }
}
