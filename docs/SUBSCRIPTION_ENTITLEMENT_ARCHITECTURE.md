# Entitlement Architecture

## Evaluation order

1. Authentication  
2. Verified company membership / tenant context  
3. Company + user active status  
4. Role permission (`RolePermissionRegistry`)  
5. Subscription / trial eligibility (`EntitlementService`)  
6. Feature entitlement (plan snapshot)  
7. Usage limits (`UsageLimitService` + `saas_usage_locks`)

## Modes

| Mode | When | Behavior |
|------|------|----------|
| `compatibility_open` | `subscription_enforcement = false` | Operational APIs allowed; onboarding flagged |
| `enforced` | enforcement enabled | Snapshot drives access |

## Feature catalog rules

- Route and offline enforcement is the single table in `FeatureAccessRules` (ADR-075)  
- Planned features (`gps.tracking`) cannot be granted as operational entitlements  
- Entitlement never bypasses accounting blockers (closing/distribution/import financial apply remain blocked)  
- Role permissions still required for financial actions

## Quota definitions

| Resource | Counted as |
|----------|------------|
| vehicles | Non-deleted `vehicles` rows |
| drivers | Non-deleted `drivers` rows |
| users | Active `company_memberships` |
| storage_bytes | Sum of `attachments.size_bytes` |

Downgrade does not delete existing records; further creates are blocked when over limit.
