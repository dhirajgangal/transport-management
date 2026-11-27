# Frontend feature availability (Phase 8A)

The feature catalog comes from `GET /platform/saas/features`. `operational` is false when the server marks a feature planned or inactive.

| Kind | Rule in the Super Admin |
|------|-------------------------|
| Planned | Checkbox disabled. Copy says the server rejects it. Includes `fastag.auto_sync`, `fastag.live_sync`, `eta.provider`, `fastag.gps_reconciliation`, `fastag.balance_alerts` |
| Synthetic | `fastag.sync.synthetic` is labeled a test adapter and is not a customer-plan checkbox |
| Implemented | Can be granted. Accounting rows say the entitlement does not bypass closing, capitalization, or distribution blockers |
| Available | Can be granted. `gps.tracking` says backend GPS does not mean mobile tracking is finished |
| Live | Badge exists for future live integrations. No live bank, payment gateway, or ETA provider is enabled |

`POST /platform/saas/features` cannot promote a catalog-planned code. The screen does not send that request. Direct API calls still return `saas_feature_not_operational`.

Hindi and Gujarati catalog names are the English strings stored by the server. Chrome labels are translated. Native-speaker review is pending.

## Phase 8B

| Surface | Availability |
|---------|----------------|
| Subscription directory and detail | Live for the loaded company. Platform totals unavailable |
| Usage and entitlements | Live. Null limit is unlimited. Planned and synthetic codes stay labeled |
| Trial extend, suspend, reactivate, enforcement | Live, with confirmation. Invalid states return the API error and stay signed in |
| Plan-change apply | Live only when a stored request id is entered. No queue |
| Renewal, create subscription, export, download, record payment | Unavailable |
| Invoices and payments | Live per company. `test` provider is synthetic. Payloads hidden |
| Audit log | Read-only. No edit or delete |
| Support access, FASTag providers, GPS retention, payment providers | Still blocked |
