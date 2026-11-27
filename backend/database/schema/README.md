# Prepared schema

The logical multi-tenant schema is documented in `docs/DATABASE.md`.

Physical domain migrations are introduced from **Phase 1** onward (auth/tenancy first), then masters, operations, and accounting.

Foundation Laravel + Sanctum tables are already migrated on `transportpro` and `transportpro_testing`.
