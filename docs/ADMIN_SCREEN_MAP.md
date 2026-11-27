# Super Admin screen map (Phase 7)

| Id | Route | V2.1 reference | API | State |
|----|-------|----------------|-----|-------|
| SA-LOGIN | `/login` | `login` | `platformLogin` | Implemented |
| SA-MFA | `/mfa` | `mfa` | `platformMfaVerify`, `platformMfaSetup`, `platformMfaConfirm` | Implemented |
| SA-DASH | `/` | `dashboard` | `platformListCompanies` (total only), `getHealth` | Partial. Revenue, trials, and subscription aggregates are unavailable on purpose |
| SA-COMPANIES | `/companies` | `companies` | `platformListCompanies` | Implemented. Filter applies to the loaded page |
| SA-COMPANY-CREATE | `/companies/new` | `company-create` | `platformCreateCompany` | Implemented |
| SA-COMPANY-DETAIL | `/companies/:companyId` | `company-detail` | `platformShowCompany`, activate, suspend, reactivate | Implemented |
| SA-PROFILE | `/profile` | `profile` | `platformSession`, `updatePreferences` | Implemented |
| SA-DENIED | `/access-denied` | `access-denied` | — | Implemented |
| SA-NOT-FOUND | unmatched | — | — | Implemented |
| SA-PLANS | `/plans` | `plans` | `getPlatformSaasPlans` | Implemented. Client filter of the full list |
| SA-PLAN-CREATE | `/plans/new` | `plans` | `postPlatformSaasPlans` | Implemented |
| SA-PLAN-DETAIL | `/plans/:planId` | `feature-matrix` | plan patch and versions | Implemented. SA22-03 matrix is on this page |
| SA22-04 | `/features` | `feature-availability` | `getPlatformSaasFeatures` | Implemented catalog. Planned and synthetic rows are not customer benefits |
| Subscriptions, audit | `/later/*` | `subscriptions`, `audit-logs` | APIs exist | Deferred to Phase 8B |
| SA22-01, SA22-02 | `/blocked/fastag-providers` | nearest `plans` | Missing | Blocked panel |
| SA22-05 | `/blocked/integration-health` | `system-health` | Only `getHealth` | Blocked panel for per-integration health |
| SA22-06, SA22-07 | `/blocked/support-access` | `support-access` | Missing | Blocked panel |
| SA22-09 | `/blocked/gps-retention` | `gps-health` | Missing | Blocked panel |
| SA22-10 | `/blocked/payment-providers` | `billing-settings` | Missing. Live gateway off | Blocked panel |
