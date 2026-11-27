# UI localization requirements — V2.2

Locales: **en**, **hi**, **gu**. No hardcoded UI strings. Locale persisted per user (`PATCH /me/preferences`). Dates/currency localized (INR; business dates `Asia/Kolkata`; API timestamps UTC).

## Key structure

`{l10n_prefix}.{element}` — prefixes per screen are in `docs/UI_V2_2_SCREEN_INVENTORY.json` (`l10n_prefix`).

| Namespace | Screens |
|-----------|---------|
| `cashCredit.*` | M22-CC-01…04 |
| `compensation.*`, `salary.*`, `driver.compensation.*` | M22-DC-01…06 |
| `advance.*`, `driver.advance.*` | M22-DA-01…03 |
| `expense.vehicleDaily.*`, `expense.approval.*` | M22-VE-01/02 |
| `fastag.*` | M22-FT-01…15 |
| `mileage.*`, `driver.tripCompletion.*`, `trip.verify.*`, `fuel.history.*` | M22-FM-01…11 |
| `sync.queue.*`, `saas.featureLocked.*` | M22-SH-01/02 |
| `admin.*` | SA22-01…10 |

Shared enumerations (single source, reused by all screens):

| Key | Values |
|-----|--------|
| `mileage.method.*` | `tank_balance`, `full_tank_to_full_tank`, `purchased_fuel_estimate` |
| `mileage.status.*` | `complete`, `incomplete`, `unavailable`, `estimated`, `invalid` |
| `common.value.unknown` | Unknown placeholder |
| `common.badge.actual` / `common.badge.estimated` | Measurement kind |
| `fastag.badge.*` | `manual`, `individual`, `shared`, `planned`, `synthetic`, `verified`, `revoked` |
| `fastag.balance.*` | `calculated`, `verified`, `difference`, `unknown` |
| `feature.availability.*` | `available`, `implemented`, `planned`, `synthetic` |
| `workflow.status.*` | `entered`, `recorded`, `accrued`, `approved`, `posted`, `paid`, `pending_sync`, `failed`, `conflict` |
| `compensation.type.*` | `salaried_driver`, `daily_rate_driver` |
| `fastag.entry.mode.*` | `toll`, `trip_aggregate`, `daily_aggregate`, `recharge`, `refund` |
| `fuel.movement.*` | `transfer_in`, `transfer_out`, `drain`, `other` |

## Glossary (new V2.2 terms)

Gujarati terms already used in the V2.1 kit are reused verbatim. Hindi and new Gujarati terms below are **draft** and require native-speaker review before release.

| Key | English | Hindi (draft) | Gujarati |
|-----|---------|---------------|----------|
| cashCredit | Cash Credit | कैश क्रेडिट | કેશ ક્રેડિટ |
| drawdown | Drawdown | निकासी | ઉપાડ |
| principalRepayment | Principal repayment | मूलधन भुगतान | મુદ્દલ ચુકવણી |
| interest | Interest | ब्याज | વ્યાજ |
| creditLimit | Credit limit | क्रेडिट सीमा | ક્રેડિટ મર્યાદા |
| availableCredit | Available credit | उपलब्ध क्रेडिट | ઉપલબ્ધ ક્રેડિટ |
| dailyAllowance | Daily allowance | दैनिक भत्ता | દૈનિક ભથ્થું |
| dailyWage | Daily wage | दैनिक मज़दूरी | દૈનિક મજૂરી |
| dailyCompensation | Daily compensation | दैनिक पारिश्रमिक | દૈનિક મહેનતાણું (V2.1) |
| inclusiveDays | Days (inclusive) | दिन (दोनों दिन सहित) | દિવસ (બંને દિવસ સહિત) |
| driverAdvance | Driver advance | ड्राइवर अग्रिम | સિલક (V2.1) |
| reimbursement | Reimbursement | प्रतिपूर्ति | વળતર |
| pendingApproval | Pending approval | स्वीकृति लंबित | મંજૂરી બાકી |
| post | Post to accounts | खाते में दर्ज करें | હિસાબમાં નોંધો |
| fastagWallet | FASTag wallet | FASTag वॉलेट | FASTag વૉલેટ |
| sharedWallet | Shared wallet | साझा वॉलेट | સંયુક્ત વૉલેટ |
| individualWallet | Individual wallet | व्यक्तिगत वॉलेट | વ્યક્તિગત વૉલેટ |
| recharge | Recharge | रिचार्ज | રિચાર્જ |
| refund | Refund | धनवापसी | રિફંડ |
| reversal | Reversal | उलटाव | રિવર્સલ |
| statementImport | Statement import | स्टेटमेंट आयात | સ્ટેટમેન્ટ ઇમ્પોર્ટ |
| columnMapping | Column mapping | कॉलम मिलान | કૉલમ મેપિંગ |
| reconciliation | Reconciliation | मिलान | મેળવણી (V2.1) |
| difference | Difference | अंतर | તફાવત (V2.1) |
| calculatedBalance | Calculated balance | गणना की गई शेष राशि | ગણતરી મુજબ બેલેન્સ |
| verifiedBalance | Provider-verified balance | प्रदाता द्वारा सत्यापित शेष | પ્રોવાઇડર ચકાસેલ બેલેન્સ |
| bankConnection | Bank connection (optional) | बैंक कनेक्शन (वैकल्पिक) | બેંક જોડાણ (વૈકલ્પિક) |
| syntheticProvider | Synthetic test provider — not a bank | सिंथेटिक परीक्षण प्रदाता — बैंक नहीं | સિન્થેટિક ટેસ્ટ પ્રોવાઇડર — બેંક નથી |
| planned | Planned — not available yet | नियोजित — अभी उपलब्ध नहीं | આયોજિત — હજુ ઉપલબ્ધ નથી |
| odometer | Odometer | ओडोमीटर | ઓડોમીટર |
| odometerDistance | Odometer distance | ओडोमीटर दूरी | ઓડોમીટર અંતર |
| gpsDistance | GPS distance (estimate) | GPS दूरी (अनुमान) | GPS અંતર (અંદાજ) |
| tankReading | Tank reading | टैंक रीडिंग | ટાંકી રીડિંગ |
| openingTank | Opening tank (litres) | प्रारंभिक टैंक (लीटर) | શરૂઆતની ટાંકી (લિટર) |
| closingTank | Closing tank (litres) | अंतिम टैंक (लीटर) | છેલ્લી ટાંકી (લિટર) |
| fullTank | Full tank | फुल टैंक | ફુલ ટાંકી |
| tankBalance | Tank balance method | टैंक बैलेंस विधि | ટાંકી બેલેન્સ પદ્ધતિ |
| fullTankToFullTank | Full tank to full tank | फुल टैंक से फुल टैंक | ફુલ ટાંકીથી ફુલ ટાંકી |
| purchasedFuelEstimate | Purchased fuel estimate | खरीदे गए ईंधन का अनुमान | ખરીદેલા ડીઝલ પરથી અંદાજ |
| actualMileage | Actual mileage | वास्तविक माइलेज | વાસ્તવિક માઇલેજ |
| estimatedMileage | Estimated mileage | अनुमानित माइलेज | અંદાજિત માઇલેજ |
| kmPerLitre | KM/L | किमी/लीटर | કિમી/લિટર |
| expectedMileage | Expected mileage | अपेक्षित माइलेज | અપેક્ષિત માઇલેજ |
| lowMileageWarning | Low-mileage warning | कम माइलेज चेतावनी | ઓછા માઇલેજની ચેતવણી |
| fuelTransfer | Fuel transfer | ईंधन स्थानांतरण | ડીઝલ ટ્રાન્સફર |
| fuelDrain | Fuel drain | ईंधन निकासी | ડીઝલ ડ્રેન |
| purchasedCostPerKm | Purchased fuel cost per KM | खरीदे गए ईंधन की लागत प्रति किमी | ખરીદેલા ડીઝલનો ખર્ચ પ્રતિ કિમી |
| completedTripPeriod | Completed-trip period summary | पूर्ण यात्रा अवधि सारांश | પૂર્ણ ટ્રીપ સમયગાળાનો સારાંશ |
| provisional | Provisional — server will confirm | अस्थायी — सर्वर पुष्टि करेगा | કામચલાઉ — સર્વર પુષ્ટિ કરશે |
| pendingSync | Saved on device — pending sync | डिवाइस पर सहेजा — सिंक बाकी | ડિવાઇસમાં સાચવ્યું — સિંક બાકી |
| unknown | Unknown | अज्ञात | અજ્ઞાત |
| liveGatewayDisabled | Live payment gateway disabled | लाइव भुगतान गेटवे बंद | લાઇવ પેમેન્ટ ગેટવે બંધ |
| supportAccess | Support access | सहायता पहुँच | સપોર્ટ ઍક્સેસ (V2.1) |
| retention | Data retention | डेटा प्रतिधारण | ડેટા જાળવણી |

## Rules

- Do not translate API enum values; map them to keys above.
- Numbers use Western digits in all locales unless product approves native numerals.
- Text expansion: allow ≥ 40% growth for hi/gu in buttons and chips; chips wrap or truncate with full text in accessibility label.
- Server error codes (e.g. `period_locked`, `payment_account_required`, `subscription_feature_unavailable`) map to `errors.{code}` keys in all three locales; fallback shows server message.
- Brand/product names stay untranslated: FASTag, TransportPro, GPS, UPI, KM/L.
