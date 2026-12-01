# Mobile screen map — Phase 1 foundation

176 V2.2 specifications stay classified in `docs/MOBILE_SCREEN_API_MATRIX.md`. This map lists only the screens this version implements. V2.2 PNGs do not exist. Comparisons use the named V2.1 screen. None of these rows are approved visual baselines.

| Route | V2.1 reference | What is shown |
|-------|----------------|---------------|
| `/` | `shared:welcome` | Brand, subtitle, and session restore. The start button is not a way past login. |
| `/login` | `shared:login` | Identifier, password, unavailable forgot-password note, login. |
| `/companies` | `shared:company-switch` | Memberships returned by the API. No sample company names. |
| `/language` | `shared:language` | English, Hindi, Gujarati. |
| `/theme` | `shared:settings` appearance row | System, light, dark. There is no separate theme PNG. |
| `/(app)/home` | `company:owner-dashboard` | Owner shell: greeting, company, month, income card, four stat tiles, module grid, today's work, plan row. Amounts and trip rows stay unavailable. Sample ₹4,85,000, 24, 12, and TRP-001 are not shown. |
| `/(app)/profile` | `shared:profile` | Name and contact from `GET /me`. Password and devices are unavailable. Logout works. |
| `/(app)/finance` | No financial PNG is used as a screen | Owner sees the unavailable state. Staff and driver see permission denied. |
| `/expired` | No dedicated PNG. Structure follows `shared:error-state` | Token is cleared. Pending SQLite rows are not deleted. |
| `/denied` | `shared:access-denied` | Permission denied. Unexpected roles include the partner explanation. |
| `/offline` | `shared:onboarding-offline` and `shared:offline-sync` | Offline copy. The sample queue (EXP-102, counts) is not shown. Sync stays off. |
| `/error` | `shared:error-state` | Retry restores the session. |
| `/subscription` | `company:subscription` | Status, price snapshot, and dates only when `subscription.read` is present and `GET /subscription/current` succeeds. Sample plan counts are not shown. |
| `/subscription-restricted` | `company:feature-locked` | Entitlement denial copy. No upgrade charge. Live payment stays unavailable. |

Driver navigation does not include owner finance. Hidden tabs are not the security boundary: `/(app)/finance` checks the role and the API remains authoritative.

## UI pilot, 29 November 2026

`home`, `vehicles`, `trips`, `accounts` and `more` are tabs in `app/(app)/(tabs)/`. Every other signed-in route is pushed above them. This supersedes the Profile row above for routing.

| Route | V2.1 reference | What is shown |
|-------|----------------|---------------|
| `/(app)/more` | none (hub) | Account card, business and account rows, log out. A driver sees their profile here |
| `/(app)/profile` | `shared:profile` | Account card, personal information, password and devices (unavailable), log out |
| `/(app)/settings` | `shared:settings` | Language, appearance, notifications and help (unavailable) |
| `/(app)/masters` | `company:masters` | Categories, vehicle types, locations, routes, materials |
