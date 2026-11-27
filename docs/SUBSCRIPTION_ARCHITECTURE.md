# Subscription Architecture (Phase 6)

Platform SaaS billing is **separate** from tenant transport accounting journals.

## Components

| Layer | Responsibility |
|-------|----------------|
| `saas_feature_catalog` | Stable feature codes + availability (`planned` / `implemented` / `available`) |
| `saas_plans` + `saas_plan_versions` | Effective-dated pricing, limits, entitlement snapshots |
| `saas_subscriptions` | Company lifecycle + frozen snapshots |
| `saas_invoices` / payments | Platform billing records |
| `EntitlementService` | Auth → membership → role → subscription → feature → quota |
| `TestPaymentProvider` | Signature-verified test adapter (no live charges) |

## Compatibility strategy

Existing companies default to `subscription_enforcement = false` (**compatibility_open**).  
They are not locked by introducing tables. Enforcement is enabled when:

- trial is activated, or
- checkout starts, or
- platform calls `enable-enforcement`

No automatic permanent unlimited grants.

## Unresolved commercial policies (blocked)

- Grace period after expiry (`saas.grace_period_enabled = false`)
- Proration (`saas.proration_enabled = false`)
- Repeat trials (`saas.repeat_trial_allowed = false`)
- Automatic renewal charges (`saas.automatic_renewal_charges_enabled = false`)
- Live payment gateway (`saas.live_gateway_enabled = false`)

See `BLOCKERS.md` / ADR-043.
