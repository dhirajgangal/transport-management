# Mobile Phase 1 implementation plan

Phase 9 stops at the API handoff. This plan is the first React Native slice. Do not start it until the Phase 9 gate is explicitly approved.

## In scope for that later slice

1. Expo app shell in `mobile/`: TypeScript, the frozen V2.1 tokens, Light / Dark / System, and English, Hindi, and Gujarati.
2. Secure token storage and the mobile login, logout, device list, and company select calls in `docs/MOBILE_AUTH_SECURITY.md`.
3. Encrypted SQLite using `docs/MOBILE_SQLITE_SCHEMA_HANDOFF.md` and the sync loop in `docs/MOBILE_SYNC_INTEGRATION_GUIDE.md`.
4. Driver assigned trips, trip start and complete, diesel, driver expenses, odometer, and receipt photos. No freight, profit, or other vehicles.
5. Owner and staff reads that Phase 9 marked `API_READY`: compensation rates, the vehicle-expense approval queue, and fuel-tank movement history.
6. Fleet mileage only with an explicit actual or estimated basis, and with the pending cross-month label visible.

## Out of scope until a later approval

- Live payment gateway and live FASTag bank sync.
- FASTag reversal.
- Map tiles, ETA, and WebSocket GPS.
- Background location on a device, until `B-GPS-02` copy is approved.
- Financial posting that `docs/BLOCKERS.md` still withholds: historical import apply, distribution finalize where policy is open, prepaid insurance recognition, and capitalization.
- Generating the 29 missing V2.2 PNG pairs. Use the nearest V2.1 reference named in `docs/MOBILE_SCREEN_API_MATRIX.md`.
- Replacing the three approved Super Admin baselines or the eleven unapproved candidates.

## Build order

1. Auth and company context, with a cross-tenant denial test against the API.
2. Sync bootstrap and one allowlisted write (`trip.create` or `diesel.create`) with uuid replay.
3. Driver trip day, including offline queue and attachment retry.
4. The three new read screens, still without posting from the approval list unless the user has `expenses.post` and confirms a separate post action.
5. Subscription read and the locked-feature state. Checkout stays a blocked panel while `B-SaaS-02` is open.

## Acceptance for that slice

- Device screenshot compared with the V2.1 PNG for every screen that has one.
- No token in AsyncStorage or plaintext SQLite.
- Pending operations survive logout and subscription expiry.
- Driver payloads from the API still omit commercial fields.
