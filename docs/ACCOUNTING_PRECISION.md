# Accounting precision (T-04 / Phase 4A)

`App\Domain\Shared\Support\Money` uses **BCMath** for authoritative arithmetic.

- Scale: 2 decimal places (INR)
- API amounts: strings (`"8200.00"`)
- `normalize()` rejects >2 decimal places for money amounts
- `multiply()` accepts higher-precision factors (qty/rate) then half-up rounds to scale
- `add` / `subtract` / `compare` / `roundHalfUp` are BCMath-based
- Eloquent float casts may appear on read paths only via `toApiString()` — never for posting math

Blocker **T-04** resolved for Phase 4A gate.
