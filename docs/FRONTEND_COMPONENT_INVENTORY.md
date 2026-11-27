# Frontend component inventory (Phase 8A)

| Component | Path | Use |
|-----------|------|-----|
| Button, TextField, Card, Badge, Skeleton, EmptyState, ErrorState | `src/components/ui.tsx` | Controls and states |
| DecimalValue | `src/components/DecimalValue.tsx` | Decimal strings and unknown |
| FeatureAvailability | `src/components/FeatureAvailability.tsx` | Planned, synthetic, live, available, implemented |
| ConfirmDialog | `src/components/ui.tsx` | Plan, trial, suspend, reactivate, plan change, and enforcement. Confirm disables while pending |
| UnavailableChart | `src/components/UnavailableChart.tsx` | Empty Recharts frame when no series exists |
| AppShell | `src/components/shell/AppShell.tsx` | Sidebar, drawer, header, language, theme, logout |
| Company table | `src/features/companies/CompanyListPage.tsx` | TanStack Table legacy API |
| Suspend dialog | `src/features/companies/CompanyDetailPage.tsx` | Radix dialog |
| ErrorBoundary | `src/app/ErrorBoundary.tsx` | Render errors |
| Plan list, create, detail | `src/features/plans/` | Plans, version form, matrix, preview |
| Feature catalog | `src/features/plans/FeatureCatalogPage.tsx` | Server catalog with locked rows |
| Subscription list and detail | `src/features/subscriptions/` | Company page, stored snapshot, usage meters, lifecycle actions |
| UsageMeter | `src/features/subscriptions/UsageMeter.tsx` | Zero, unknown, unlimited, within, and over-limit |
| Billing and invoice | `src/features/billing/` | Per-company invoices and payment attempts |
| Audit log and event | `src/features/audit/` | Read-only events with redacted meta |

Blocked screens render a disabled button and an explanation. They do not submit.
