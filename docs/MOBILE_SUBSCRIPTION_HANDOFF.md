# Mobile subscription handoff

Live payment collection stays off. `live_gateway_enabled` is false. Provider `test` is a synthetic adapter. Do not present it as a bank or a card network.

## Tenant routes

| Method | Path | Use |
|--------|------|-----|
| GET | `/api/v1/subscription/plans` | Catalog the company may see |
| GET | `/api/v1/subscription/current` | Current subscription, or `subscription: null` |
| GET | `/api/v1/subscription/usage` | Usage and limits. A null limit means unlimited, not zero |
| POST | `/api/v1/subscription/trial` | One trial when the plan version allows it |
| POST | `/api/v1/subscription/plan-change-requests` | Stores a request. It does not prorate |
| POST | `/api/v1/subscription/checkout` | Starts `pending_payment`. No live charge |
| GET | `/api/v1/subscription/payments/{uuid}` | Status of that attempt |
| POST | `/api/v1/subscription/renew` | Extends a renewable active or past-due period. It does not charge a card |
| GET | `/api/v1/subscription/invoices` | Invoice history. Amounts are decimal strings |

Owners with `subscription.manage` can start a trial, checkout, and renew. Drivers cannot. Staff read access follows `subscription.read`.

## Behavior that stays fixed

- Repeat trials stay blocked (`B-SaaS-04`, `repeat_trial_allowed` false).
- Grace after expiry is not implemented (`B-SaaS-01`).
- Proration, automatic renewal charges, and downgrade policy are not implemented (`B-SaaS-03`, `B-SaaS-05`).
- When the subscription expires, operational sync is rejected. Pending offline operations stay on the device.
- Platform trial extension, suspend, and reactivate are Super Admin session routes. They are not mobile calls. Reactivation of a suspended row sets status `active` because that is what `SubscriptionLifecycleService::reactivate` does.

## FASTag beside the subscription

Manual FASTag does not need a bank connection. Accounts may be individual or shared. Tolls may be individual or aggregate. Recharge, refund, statement import, and reconciliation already have tenant routes.

`POST .../refunds` is the approved money movement for a refund. There is no reversal route (ADR-053). Live automatic statement sync stays unavailable (`B-FASTAG-01`). A connection whose provider is `test` is synthetic.

Entitlement features named `fastag.auto_sync`, `fastag.live_sync`, and `eta.provider` stay planned. They cannot be sold by editing the catalog row.
