# Subscription requirements (Phase 6)

**Status:** Implemented (backend API) — live gateway **not** approved.

Derived from V2.1 design kits. Sample plan prices and fourteen-day trials in designs are **illustrative**, not production defaults. Plans are Super Admin configurable.

## Implemented capabilities

- Dynamic subscription plans with versioned pricing/limits/features  
- Configurable trials (server-authoritative)  
- Feature catalog with planned/implemented/available  
- Vehicle/driver/user/storage limits with lock-based enforcement  
- Renewal/expiry/upgrade-downgrade request flows  
- Verified test payment adapter (signed events, dedup, amount/currency checks)  
- Backend entitlement enforcement including sync  
- Compatibility mode for existing companies without silent lockout  

## Access model

Drivers must not manage billing. Owner `subscription.manage` / settings required for trial/checkout/renew. UI is not a security boundary.

## Pending approval (do not invent)

- Grace period behavior after expiry  
- Live payment gateway / app-store provider  
- Exact expiry UX beyond write blocking (export-only etc.)  
- Final price list, taxes, default trial duration, free-trial eligibility marketing rules  
- Downgrade operational policy beyond “keep data, block creates”  
- Proration and automatic renewal charges  
