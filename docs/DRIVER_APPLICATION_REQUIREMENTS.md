# Driver Application Requirements

Source: client handwritten Gujarati document **“Driver Login Details”** (Nov 2026), plus confirmed Nov 2026 compensation/expense clarifications (ADR-037).

Status: **Accepted for capture in Phase 3.1B operational APIs.** Compensation **posting** and advance **journal settlement** remain Phase **4E**. React Native driver UI remains prompt **02** (after API gates).

## 1. Driver compensation types

| Code | Gujarati | Meaning |
|------|----------|---------|
| `salaried_driver` | પગારવાળા ડ્રાઇવર | Monthly salary employee; may receive **daily allowance** separately |
| `daily_rate_driver` | વર્ધીવાળા ડ્રાઇવર | Paid by **daily wage** (vardhi); not monthly salary |

Rules:

- Preserve existing `drivers.salary_type` / `salary_amount` (monthly salary and legacy configs).
- Keep **monthly salary**, **daily allowance**, and **daily wages** as separate concepts — never merge.
- Do **not** auto-award both daily allowance and daily wages for the same driver/period.
- Company- and driver-specific rates are **effective-dated**; historical rate snapshots preserved on entries.
- Client seed defaults (configurable, **never hardcoded** in calculation code):
  - Salaried daily allowance: ₹900 / day
  - Daily-rate wage: ₹1400 / day (₹2400 was incorrect — replaced)
- **Formula (B-DRV-01 resolved / ADR-037 + ADR-040):** `Total compensation = Approved eligible days × Applicable daily rate`.
  - Inclusive calendar days in company TZ: departure and return both count; same-day = 1; Mon→Wed = 3; no seven-day cap.
  - Salaried daily allowance is **in addition to** monthly salary (client YES; e.g. 15,000 + 10×900 = 24,000).
  - Examples: 7×900=6300; 10×900=9000; 15×900=13500; 7×1400=9800; 10×1400=14000; 15×1400=21000.
  - Exact BCMath arithmetic.
  - Cross-month compensation allocation remains open where unapproved.

## 2. Driver trip entry (parent round trip — ADR-034)

The driver starts **one** parent round trip and adds multiple freight movements to it. They must **not** create a new parent trip for every origin→destination freight.

Example (one parent trip, four freight entries):

1. Amreli → Ankleshwar  
2. Ankleshwar → Ahmedabad  
3. Ahmedabad → Deesa  
4. Deesa → Amreli  

Shared expenses, diesel, advances, and compensation belong to the parent trip. Completing one freight movement does not complete the parent — only the authorized round-trip complete action does.

Required / supported fields:

| Field | Required | Notes |
|-------|----------|-------|
| Authenticated driver name | Auto | From driver profile |
| Assigned vehicle registration | Auto | From open assignment only |
| Trip date | Yes | Planned / business date (parent) |
| Departure / return locations | Yes | Parent trip endpoints |
| Per-load origin / destination | Yes | Each freight movement |
| Loaded material | Per freight load | Not required for empty travel |
| Estimated weight | Optional | Nullable; distinct from freight |
| Freight amount | Optional | See §7 visibility exception |

Multi-load and multi-stop architecture (Phase 3.1B) applies. Unauthorized vehicle selection is rejected. Empty travel segments earn no freight.

## 3. Driver expense categories

Client-requested codes (system categories; preserve prior defaults and IDs):

| Code | EN | HI | GU | Entry mode |
|------|----|----|----|------------|
| `loading_labour` | Loading labour | लोडिंग मजदूरी | લોડિંગ મજૂરી | amount_only |
| `unloading_labour` | Unloading labour | अनलोडिंग मजदूरी | અનલોડિંગ મજૂરી | amount_only |
| `entry_fee` | Entry fee | एंट्री शुल्क | એન્ટ્રી ફી | amount_only |
| `gate_pass_fee` | Gate pass fee | गेट पास शुल्क | ગેટ પાસ ફી | amount_only |
| `pan_mava` | Pan and mava expense | पान-मावा खर्च | પાન-માવા ખર્ચ | amount_only |
| `daily_driver_allowance` | Daily driver allowance | दैनिक भत्ता | દૈનિક ભથ્થું | amount_only |
| `daily_rate_driver_wages` | Daily-rate driver wages | वर्धी मजदूरी | વર્ધી મજૂરી | amount_only |
| `greasing` | Greasing expense | ग्रीसिंग खर्च | **ગ્રીસ ફોડાય** | amount_only |
| `ticket_fare` | Driver Home-to-Truck Travel Fare | ड्राइवर घर-से-ट्रक यात्रा भाड़ा | ટિકિટ ભાડું | amount_only |
| `weighbridge` | Weighbridge expense | वजनकांटा खर्च | વજનકાંટા ખર્ચ | amount_only |
| `roadside_garage` | Roadside garage expense | रोडसाइड गैराज खर्च | રોડસાઈડ ગેરાજ ખર્ચ | description_and_amount |
| `other_driver` | Other expense | अन्य खर्च | અન્ય ખર્ચ | name_and_amount |

**B-DRV-02 resolved (ADR-037):** `ticket_fare` (conceptual alias `driver_travel_fare`) = driver’s travel fare from home to the truck location. Record actual amount; optional description/receipt. Not toll, not freight income.

**Greasing:** regular trip expense; actual amount only; repeats allowed; counted once on the parent round trip; never auto-generated; never duplicated per load.

## 4. Repeated expenses

- Unlimited legitimate repeats of the same category on one trip (e.g. greasing, loading labour 4+, entry/gate/weighbridge 5–6+).
- Category is **not** a uniqueness key.
- Duplicate protection: `client_uuid` + Idempotency-Key only.
- Optional receipt photo and notes.

## 5. Advances (B-11)

સિલક = driver advance, not automatic expense. Actual expenses separate. Settlement workflow (advance issued / additional / utilization / return / reimbursement / outstanding) is operational in 3.1B; **journals in 4E**. Never double-count advances, expenses, and compensation.

## 6. Permissions

Drivers: own vehicle, trips, loads, operational expenses, own advance summary, own compensation entries.

Never: company profit, partner capital/distribution, party statements, pump balances, other drivers’ confidential financials.

## 7. Optional driver freight (ADR-033)

**Conflict resolved:** Existing rule strips freight from driver **commercial reads**. Client requests optional freight **input**.

**Decision:** Drivers may **write** optional `freight_amount` / `estimated_weight` on loads of trips assigned to them. API may **echo** the submitted load freight on that write/read of own assigned trip loads only. Drivers still must not receive:

- Company freight aggregates / reports
- Profit / contribution previews
- Party / pump balances
- Partner / capital / distribution data

`null` freight ≠ `0.00` freight. Missing stays null until entered.

## 8. Mobile UI (future — prompt 02)

Driver dashboard; profile + compensation type; **start one round trip**; add multiple freight entries / route stops / repeated expenses; diesel purchases; advance utilization; daily compensation (show eligible days, rate, calculated amount; **no 7-day max**); greasing with corrected Gujarati; home-to-truck travel fare; **complete parent round trip**; offline pending; sync status. Premium blue theme; light/dark; en/hi/gu. Do not force a new trip per freight movement. Do not begin frontend until API gates.

## 9. Offline readiness (Phase 5)

Prepare records with client UUIDs, idempotency, timestamps, pending refs, conflict detection. Full offline engine **not** in 3.1B.

## 10. Phase mapping

| Work | Phase |
|------|-------|
| Types, rates config, categories, optional freight write, repeated expenses, compensation entry capture | **3.1B** (clarifications applied at 4B checkpoint) |
| Compensation / advance journal posting | **4E** |
| Driver RN screens | **prompt 02** after API gates |
