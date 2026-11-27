# Chart of Accounts (Phase 4A)

Company-scoped system accounts seeded idempotently via `ChartOfAccountsSeeder` / `POST /accounting/accounts/seed` / `php artisan accounting:seed-coa`.

Classifications: `asset`, `liability`, `equity`, `income`, `expense`.

| Code | Name | Class |
|------|------|-------|
| 1000 | Cash | asset |
| 1010 | Bank | asset |
| 1100 | Party receivables | asset |
| 1200 | Driver advances | asset |
| 1300 | FASTag prepaid balance | asset |
| 1400 | Other receivables | asset |
| 1500 | Vehicle assets | asset |
| 2000 | Fuel pump payables | liability |
| 2100 | Driver salary payable | liability |
| 2110 | Driver compensation payable | liability |
| 2200 | Driver reimbursement payable | liability |
| 2300 | Customer advances | liability |
| 2400 | Partner payable | liability |
| 2500 | Vehicle loan liability | liability |
| 2600 | Other payables | liability |
| 3000 | Opening balance offset | equity |
| 3100 | Partner capital | equity |
| 3200 | Retained earnings | equity |
| 4000 | Freight income | income |
| 4100 | Other transport income | income |
| 5000–5900 | Operating expenses (diesel, labour, toll, driver costs, etc.) | expense |

Labels include English / Hindi / Gujarati. Custom non-system accounts allowed. Accounts with posted lines cannot be deleted. These codes are **definitions**, not automatic posting instructions.
