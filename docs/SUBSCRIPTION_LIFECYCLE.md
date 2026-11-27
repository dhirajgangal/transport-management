# Subscription Lifecycle

Server-authoritative timestamps only.

## Statuses

`trial_active` → `trial_expired`  
`pending_payment` → `active` (verified payment only)  
`active` → `past_due` / `expired` / `cancelled` / `suspended`  
`suspended` → `active` (authorized reactivation)

## Transitions

| Action | From | To |
|--------|------|----|
| Start trial | none | trial_active |
| Scheduler / expireTrial | trial_active | trial_expired |
| Extend trial (platform) | trial_* | trial_active |
| Checkout | trial/expired/cancelled | pending_payment |
| Verified payment | pending_payment | active |
| Renew (after verified pay) | active/past_due | active |
| Payment failure | active | past_due |
| Period end scheduler | active | expired |
| Cancel | open | cancelled |
| Suspend / reactivate | active ↔ suspended |

## Guards

- No concurrent open subscriptions for a company (service + locks)  
- Duplicate trial blocked when `trial_consumed` and `repeat_trial_allowed=false`  
- Paid activation **never** from client success alone  

Plan changes create `saas_plan_change_requests` with `proration_blocked=true` until commercial policy exists.
