# Mobile Phase 5 implementation plan

Status: **implemented at the human approval gate**. Persistence is refused until SQLCipher is verified. Do not start Phase 6.

## Proposed scope

Operational offline synchronization for trip, diesel, and expense drafts that the existing sync protocol already accepts:

- Keep protocol `1.0`.
- Queue only operations the sync contract already describes.
- Keep pending rows when the user logs out, switches company, or the subscription expires. Quarantine with `UPDATE`. Do not delete them.
- Financial mutations stay online-only. Do not queue journal posting, receipts, payments, capital movements, settlements, FASTag posting, or loan payments in SQLite.
- Do not store banking credentials, provider secrets, or attachment bytes in SQLite.
- SQLite remains unencrypted until a production SQLCipher decision.

## Out of this plan

- GPS collection and live maps.
- Live FASTag banks and payment providers.
- Partner distribution posting and monthly closing.
- Automatic freight recognition.
- A refresh-token protocol.

## Before coding

1. Human approval of the Phase 4 device checklist in `docs/MOBILE_TESTING.md`.
2. Re-read `docs/API_PROGRESS.md`, `docs/DECISIONS.md`, `docs/BLOCKERS.md`, and the sync routes.
3. Confirm which operations the server accepts on `POST /sync/push` before queueing any of them.

## Gate

Typecheck, lint, Jest, Expo Doctor, and the Laravel sync tests. `transportpro` is not wiped. Stop for visual approval. Do not start GPS.
