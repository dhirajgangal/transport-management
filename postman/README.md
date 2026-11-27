# TransportPro Postman collection

## Files

- `TransportPro_API.postman_collection.json` — Phase 0–4F API requests
- `TransportPro_Local.postman_environment.json` — local `baseUrl`, token, company/test IDs

## Setup

1. Import both files into Postman.
2. Select **TransportPro Local**.
3. Login via `Auth / Mobile Login` and set `token` from the response (or use collection auth).
4. Set `companyId` from membership context (`X-Company-Id` header is applied on tenant requests).

## Security

Never commit real credentials, production tokens, or customer financial exports.

## Verification (this gate)

Synthetic requests exercised via PHPUnit against `transportpro_testing` (not live Postman runner):

- Reports (vehicle/group/company/trial balance/cash flow/annual)
- Monthly closing prepare → validate → calculate → review → finalize (`closing_policy_blocked`)
- Report export XLSX/PDF + cross-tenant denial + driver denial

OpenAPI version for this gate: **0.11.0**.
