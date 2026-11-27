# Report export security (Phase 4F)

- Verified tenant membership + `reports.export` (owners) or manage
- Drivers cannot export
- Staff lack `reports.export` by default
- Super Admin has no unrestricted tenant financial export path here
- Private storage only; download re-checks company scope
- Expiring exports (`expires_at`, default 7 days)
- Idempotency key per company for duplicate request prevention
