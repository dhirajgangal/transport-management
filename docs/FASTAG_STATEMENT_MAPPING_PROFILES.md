# FASTag Statement Mapping Profiles

Table: `fastag_statement_mapping_profiles` (versioned).

- System profile `generic_v1` (company_id null): EN/HI/GU header aliases
- Amount modes: `signed` | `debit_credit_columns`
- Timezone default `Asia/Kolkata`
- Company-specific profiles allowed; never invent live bank layouts

API: `GET /accounting/fastag/statement-mapping-profiles`
