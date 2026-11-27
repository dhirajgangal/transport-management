# Frontend testing (Phase 8A)

Node on this machine: **v22.12.0**. ESLint and React Router prefer a newer 22.x. They still exited 0.

| Check | Command | Result |
|-------|---------|--------|
| Unit | `npx vitest run` | 12 tests passed after the version-draft test was added to the Phase 7 set of 11 |
| Lint | `npx eslint .` | Passed |
| Types | `npx tsc -b --pretty false` | Passed |
| Build | `npx vite build` | Passed. Main JS **498.35 KB** (157.31 KB gzip). Phase 7 main chunk was about 1.06 MB (327 KB gzip) |
| Mocked browser | `npx playwright test` | 7 passed |
| Live browser | `npx playwright test -c playwright.api.config.ts` | 5 passed against `transportpro_e2e` |

The live suite logs in through Sanctum, creates a plan, adds a version, rejects `fastag.auto_sync`, checks a duplicate code, logs out, and confirms MFA. It is not the mocked suite. PHPUnit remains the backend suite: **252 passed / 1746 assertions** on `transportpro_testing`.

`transportpro_e2e` is created by `backend/scripts/create-e2e-database.php` and rebuilt with `migrate:fresh` only for that database. `E2ePlatformSeeder` refuses any other database name. The disposable users use the factory password `password`.

Screenshots:

- `super-admin/e2e/screenshots/plans-light-desktop.png`
- `super-admin/e2e/screenshots/plans-dark-desktop.png`
- `super-admin/e2e/screenshots/plans-gujarati.png`
- `super-admin/e2e/screenshots/plans-hindi.png`
- `super-admin/e2e/screenshots/plans-mobile.png`
- `super-admin/e2e/screenshots/plans-api-light-desktop.png`
- `super-admin/e2e/screenshots/plans-api-dark-desktop.png`
- `super-admin/e2e/screenshots/plans-api-gujarati.png`
- `super-admin/e2e/screenshots/plans-api-hindi.png`
- `super-admin/e2e/screenshots/plans-api-mobile.png`

Reviewed: the mocked list shows `INR 610.00` and `Unknown` for a null yearly price. The live detail shows version 1 at `499.50` and version 2 at `610.25`, with null limits labeled Unlimited. Gujarati chrome renders in Noto Sans Gujarati. Catalog feature names stay English because that is what the API returns. Sidebar badges wrap on the narrow rail; the plan table does not overflow the page.

## Visual regression baselines (Phase 8A.2)

`playwright.config.ts` sets `updateSnapshots: 'none'`. The approved tests wait for the heading, loaded data, fonts, and images, and disable animations on `toHaveScreenshot`.

Functional mocked run, which does not include the screenshot baselines:

```powershell
npx playwright test --grep-invert "approved light baseline"
```

Approved light-theme baselines:

```powershell
npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "approved light baseline" --workers=1
```

The 14 approved rows are in `docs/ui-baseline-manifest.json`. Do not pass `--update-snapshots` again unless a human approves a changed screenshot. Dark and responsive PNGs under `e2e/screenshots/phase-8a-2/` are evidence only.

## Phase 8B

From `super-admin/` on 2026-11-26:

| Check | Command | Result |
|-------|---------|--------|
| Types | `npx tsc -b --pretty false` | Pass, including the production build |
| Lint | `npx eslint . --max-warnings 0` | Pass |
| Unit | `npx vitest run` | 6 files, **15 passed** |
| Build | `npm run build` | Pass |
| Mocked browser | `npx playwright test --grep-invert "approved light baseline"` | **12 passed** (1.1m) |
| Approved baselines | `npx playwright test e2e/phase-8a-2-visual.spec.ts --grep "approved light baseline" --workers=1` | **14 passed** (49.7s). No snapshot was rewritten |
| Live browser | `npx playwright test -c playwright.api.config.ts` with Vite `5174` and API `8010` | **6 passed** (4.9m) on `transportpro_e2e` |

The four new mocked tests cover the subscription directory, stored price and plan version, limit states, trial extension, duplicate suspend protection, an invalid status response that stays on the page, plan-change apply, decimal invoice and payment amounts, the synthetic payment label, hidden provider payloads, and redacted audit meta. Hindi hides the English page's Gujarati title line. The 390px shots keep document overflow off and let the subscription table scroll inside its card.

Live coverage: login, session 200, companies 200, plan create and version, planned-feature 422, anonymous 401, refresh, logout, and the new subscription and audit pages. A missing subscription extend returns 404 or 422 and the session stays 200. `transportpro` was not wiped.

Phase 8B screenshots under `e2e/screenshots/phase-8b/` are evidence. They are not baselines.
