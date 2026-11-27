<?php

namespace App\Domain\SaaS\Support;

use App\Domain\SaaS\Enums\FeatureAvailability;

/**
 * Stable feature identifiers. Entitlements never make unimplemented features operational.
 */
final class FeatureCatalogDefinition
{
    /**
     * @return list<array{code: string, name: string, module_group: string, availability: string, sort_order: int}>
     */
    public static function defaults(): array
    {
        $a = FeatureAvailability::Available->value;
        $i = FeatureAvailability::Implemented->value;
        $p = FeatureAvailability::Planned->value;

        return [
            ['code' => 'vehicles.manage', 'name' => 'Vehicles', 'module_group' => 'fleet', 'availability' => $a, 'sort_order' => 10],
            ['code' => 'drivers.manage', 'name' => 'Drivers', 'module_group' => 'fleet', 'availability' => $a, 'sort_order' => 20],
            ['code' => 'trips.manage', 'name' => 'Trips', 'module_group' => 'operations', 'availability' => $a, 'sort_order' => 30],
            ['code' => 'diesel.manage', 'name' => 'Diesel', 'module_group' => 'operations', 'availability' => $a, 'sort_order' => 40],
            ['code' => 'expenses.manage', 'name' => 'Expenses', 'module_group' => 'operations', 'availability' => $a, 'sort_order' => 50],
            ['code' => 'accounting.core', 'name' => 'Accounting core', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 60],
            ['code' => 'ledger.party', 'name' => 'Party ledger', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 70],
            ['code' => 'ledger.pump', 'name' => 'Pump ledger', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 80],
            ['code' => 'capital.partners', 'name' => 'Partner capital', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 90],
            ['code' => 'distribution', 'name' => 'Distribution', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 100],
            ['code' => 'loans', 'name' => 'Vehicle loans', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 110],
            ['code' => 'cash_credit', 'name' => 'Cash Credit', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 120],
            ['code' => 'fastag', 'name' => 'FASTag', 'module_group' => 'accounting', 'availability' => $i, 'sort_order' => 130],
            // FASTag: statement import + multi-provider available. Live auto_sync planned (B-FASTAG-01).
            // Synthetic sync is a separate non-production capability — never advertised as live bank product.
            ['code' => 'fastag.statement_import', 'name' => 'FASTag statement import', 'module_group' => 'fastag', 'availability' => $a, 'sort_order' => 199],
            ['code' => 'fastag.multi_provider', 'name' => 'FASTag multi-provider connections', 'module_group' => 'fastag', 'availability' => $a, 'sort_order' => 201],
            ['code' => 'fastag.sync.synthetic', 'name' => 'FASTag synthetic/test sync (non-production)', 'module_group' => 'fastag', 'availability' => $a, 'sort_order' => 198],
            ['code' => 'fastag.auto_sync', 'name' => 'FASTag live auto sync (planned)', 'module_group' => 'fastag', 'availability' => $p, 'sort_order' => 200],
            ['code' => 'fastag.live_sync', 'name' => 'FASTag live bank auto sync', 'module_group' => 'fastag', 'availability' => $p, 'sort_order' => 197],
            ['code' => 'fastag.trip_matching', 'name' => 'FASTag trip matching suggestions', 'module_group' => 'fastag', 'availability' => $a, 'sort_order' => 202],
            ['code' => 'fastag.balance_alerts', 'name' => 'FASTag balance alerts', 'module_group' => 'fastag', 'availability' => $p, 'sort_order' => 203],
            ['code' => 'fastag.gps_reconciliation', 'name' => 'FASTag GPS reconciliation', 'module_group' => 'fastag', 'availability' => $p, 'sort_order' => 204],
            ['code' => 'mileage.trip', 'name' => 'Trip fuel mileage', 'module_group' => 'operations', 'availability' => $a, 'sort_order' => 45],
            ['code' => 'reports', 'name' => 'Reports', 'module_group' => 'reports', 'availability' => $i, 'sort_order' => 140],
            ['code' => 'exports', 'name' => 'Exports', 'module_group' => 'reports', 'availability' => $i, 'sort_order' => 150],
            ['code' => 'imports', 'name' => 'Excel import', 'module_group' => 'imports', 'availability' => $i, 'sort_order' => 160],
            ['code' => 'sync.offline', 'name' => 'Offline synchronization', 'module_group' => 'sync', 'availability' => $a, 'sort_order' => 170],
            // Phase 6.1: backend GPS capability is available; mobile end-to-end remains prompt 02.
            ['code' => 'gps.tracking', 'name' => 'GPS tracking', 'module_group' => 'gps', 'availability' => $a, 'sort_order' => 180],
            // Planned — ETA/map-matching providers require approved provider decision.
            ['code' => 'eta.provider', 'name' => 'ETA provider', 'module_group' => 'gps', 'availability' => $p, 'sort_order' => 190],
        ];
    }
}
