<?php

namespace App\Domain\Fastag\Enums;

enum FastagTxnGranularity: string
{
    case IndividualTransaction = 'individual_transaction';
    case TripAggregate = 'trip_aggregate';
    case DailyAggregate = 'daily_aggregate';
}
