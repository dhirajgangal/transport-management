# Subscription × Offline Policy (Phase 6)

## Server-authoritative entitlements

Bootstrap `subscription` block is a full `EntitlementSnapshot` (status, features, limits, usage, deny codes).

Push requires operational access + `sync.offline` feature when enforcement is enabled.

## Pending operations

1. **Never silently delete** pending offline operations or receipt attachments  
2. Expired/suspended companies receive machine-readable deny codes (`subscription_trial_expired`, `subscription_expired`, …) with:
   - `preserve_pending_operations: true`
   - `preserve_attachments: true`
   - `retry_after_renewal: true`
3. Operation UUIDs remain valid for replay after renewal  
4. Client timestamps cannot bypass entitlement checks  

## Grace period

Not implemented. `grace_period_enabled=false` until commercial approval.
