import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const inventory = JSON.parse(readFileSync(join(root, 'docs/UI_V2_2_SCREEN_INVENTORY.json'), 'utf8'));
const csv = readFileSync(join(root, 'TransportPro_Mobile_UI_V2_1/screen-inventory.csv'), 'utf8')
  .split(/\r?\n/)
  .filter((line) => line.trim() !== '');

const rows = csv.slice(1).map((line) => {
  const match = line.match(/^([^,]+),([^,]+),(.*),([^,]+)$/);
  if (!match) {
    throw new Error(`Unparsed inventory row: ${line}`);
  }
  return {
    audience: match[1],
    screenId: match[2],
    titleGu: match[3].replace(/^"|"$/g, ''),
    stage: match[4],
  };
});

const mobile = inventory.screens.filter((screen) => screen.app === 'mobile');
const updatedKitIds = new Set(mobile.filter((screen) => screen.change === 'updated').map((screen) => screen.kit_id));
const newCount = mobile.filter((screen) => screen.change === 'new').length;
const updatedCount = mobile.filter((screen) => screen.change === 'updated').length;

if (rows.length !== 147) {
  throw new Error(`Expected 147 V2.1 screens, found ${rows.length}`);
}
if (newCount !== 29 || updatedCount !== 14 || rows.length - updatedCount + mobile.length !== 176) {
  throw new Error(`Screen math failed: v21=${rows.length} new=${newCount} updated=${updatedCount} mobile=${mobile.length}`);
}

const clientOnly = new Set([
  'welcome', 'onboarding-operations', 'onboarding-offline', 'language',
  'empty-state', 'error-state', 'success-state', 'loading-state', 'access-denied', 'period-locked',
]);

const overrides = {
  login: ready(['mobileLogin'], 'Bearer login. Token, user, memberships, and device are returned. No refresh-token protocol.'),
  registration: ready(['registerCompany'], 'Company and owner registration.'),
  'forgot-password': ready(['passwordForgot'], 'Reset request does not reveal whether the account exists.'),
  'reset-password': ready(['passwordReset'], 'Token reset.'),
  'company-switch': ready(['listMemberships', 'selectMembership'], 'Selection is accepted only for a verified membership.'),
  profile: ready(['getMe'], 'Current user. Password change is changePassword.'),
  settings: partial(['getMe'], 'Locale and theme preferences exist. No separate settings resource was re-audited.'),
  'live-tracking': blockedProvider(['getGpsVehiclesByVehicleLatest', 'postGpsLocationsBatch'], 'B-GPS-03', 'Latest location exists. A live map provider is not approved.'),
  'fleet-live-map': blockedProvider(['getGpsVehicles'], 'B-GPS-03', 'Fleet latest locations exist. Map tiles and ETA are not approved.'),
  'tracking-history': partial(['getGpsTripsByTripRoute', 'getGpsVehiclesByVehicleHistory'], 'Route history exists. Map rendering stays blocked by B-GPS-03.'),
  'tracking-offline': partial(['getGpsSessionsCurrent'], 'Offline GPS queue is a future client. Device background tracking was not tested.'),
  'location-sharing': blockedDecision(['postGpsConsents', 'postGpsSessions'], 'B-GPS-02', 'Consent and session APIs exist. Production consent copy is not approved.'),
  'own-route': blockedProvider(['getGpsTripsByTripRoute'], 'B-GPS-03', 'Assigned-trip route exists. Map provider is not approved.'),
  'location-denied': ready([], 'Client OS permission state. No server call. Android and iOS prompts were not tested.'),
  'subscription-checkout': blockedProvider(['postSubscriptionCheckout'], 'B-SaaS-02', 'Checkout creates a pending payment. The live gateway is disabled.'),
  'subscription-payment-pending': blockedProvider(['getSubscriptionPaymentsByUuid'], 'B-SaaS-02', 'Payment status exists for the synthetic test provider only.'),
  'subscription-change': blockedDecision(['postSubscriptionPlanChangeRequests'], 'B-SaaS-03', 'A plan-change request can be stored. Proration and automatic charges are not approved.'),
  'excel-import': blockedDecision(['postImportBatches'], 'B-18', 'Staging exists. Financial apply from historical workbooks stays blocked.'),
  'import-preview': blockedDecision(['postImportBatchesByImportBatchPreview'], 'B-18', 'Preview exists. Production financial posting from import stays blocked.'),
  'distribution-preview': blockedDecision([], 'B-03', 'Loss settlement and rounding beneficiary are not approved.'),
  'loss-preview': blockedDecision([], 'B-08', 'Partner loss settlement is not approved.'),
  'capital-allocation': blockedDecision([], 'B-14', 'What portion of investment is capitalized is not approved.'),
  'optional-freight': blockedDecision([], 'B-12', 'Freight recognition is not implemented. Drivers do not see freight revenue (ADR-071).'),
};

function ready(operationIds, note) {
  return { status: 'API_READY', operationIds, note, blockers: [] };
}
function partial(operationIds, note, blockers = []) {
  return { status: 'PARTIAL', operationIds, note, blockers };
}
function blockedProvider(operationIds, blocker, note) {
  return { status: 'BLOCKED_PROVIDER', operationIds, note, blockers: [blocker] };
}
function blockedDecision(operationIds, blocker, note) {
  return { status: 'BLOCKED_CLIENT_DECISION', operationIds, note, blockers: [blocker] };
}

function design(audience, screenId) {
  return {
    light: `TransportPro_Mobile_UI_V2_1/screens/${audience}/light/${screenId}.png`,
    dark: `TransportPro_Mobile_UI_V2_1/screens/${audience}/dark/${screenId}.png`,
    png_status: 'v21_available',
  };
}

function rolesFor(audience) {
  if (audience === 'driver') return { owner: 'none', partner: 'none', staff: 'none', driver: 'own' };
  if (audience === 'shared') return { owner: 'own', partner: 'none', staff: 'own', driver: 'own' };
  return { owner: 'full', partner: 'none', staff: 'varies', driver: 'none' };
}

function classifyV22(screen) {
  const missing = (screen.endpoints ?? []).filter((endpoint) => endpoint.status === 'missing');
  const operationIds = [...new Set([...(screen.operation_ids ?? []), ...((screen.endpoints ?? []).map((endpoint) => endpoint.operation_id).filter(Boolean))])];
  if (screen.id === 'M22-VE-02' || screen.id === 'M22-DC-01' || screen.id === 'M22-FM-04') {
    return {
      status: 'API_READY',
      operationIds,
      blockers: screen.blockers ?? [],
      note: 'Phase 9 verified the new read fields in Phase9MobileReadinessTest. Listing does not post a journal.',
    };
  }
  if (screen.id === 'M22-FM-06') {
    return {
      status: 'PARTIAL',
      operationIds,
      blockers: screen.blockers ?? [],
      note: 'Fleet read requires basis=actual or basis=estimated. Actual and estimated are never combined. B-MILE-01 and B-MILE-02 stay open.',
    };
  }
  if (screen.id === 'M22-FT-05') {
    return {
      status: 'PARTIAL',
      operationIds,
      blockers: ['B-02'],
      note: 'Toll, aggregate toll, recharge, and refund exist. Reversal was not added because a linked trip expense has no approved void policy.',
    };
  }
  if (screen.id === 'M22-FT-07' || screen.id === 'M22-FT-08') {
    return {
      status: 'BLOCKED_PROVIDER',
      operationIds,
      blockers: ['B-FASTAG-01'],
      note: 'Manual FASTag does not need a bank connection. Live issuer sync is unavailable. The synthetic provider is not a customer integration.',
    };
  }
  if (missing.length > 0 && (screen.readiness === 'future' || screen.readiness === 'blocked')) {
    return {
      status: screen.readiness === 'blocked' ? 'BLOCKED_CLIENT_DECISION' : 'BLOCKED_PROVIDER',
      operationIds,
      blockers: screen.blockers ?? [],
      note: (screen.blocked ?? []).join(' '),
    };
  }
  if (missing.length > 0) {
    return {
      status: 'API_MISSING',
      operationIds,
      blockers: screen.blockers ?? [],
      note: (screen.blocked ?? []).join(' ') || 'At least one screen endpoint has no route.',
    };
  }
  return {
    status: 'PARTIAL',
    operationIds,
    blockers: screen.blockers ?? [],
    note: 'Routes exist in OpenAPI. Phase 9 did not re-verify every response field for this screen.',
  };
}

const screens = [];

for (const row of rows) {
  if (updatedKitIds.has(row.screenId)) {
    continue;
  }
  const override = overrides[row.screenId];
  const client = clientOnly.has(row.screenId);
  screens.push({
    screen_id: row.screenId,
    name: row.titleGu,
    source: 'v2.1',
    stage: row.stage,
    roles: rolesFor(row.audience),
    operation_ids: override?.operationIds ?? [],
    request_response_schemas: override ? 'See the named operationId in docs/openapi.yaml.' : 'Not re-audited in Phase 9.',
    permissions: row.audience === 'driver' ? 'Assigned trip and own records only. No freight, profit, party or pump balances, or other vehicles.' : 'Verified membership. Permission varies by screen.',
    entitlement: 'Company subscription when the route declares a feature gate.',
    online_offline: client ? 'Local presentation. Nothing is queued.' : 'Follow the Phase 5 allowlist. Unlisted writes stay online-only.',
    attachments: row.screenId.includes('photo') || row.screenId.includes('document') ? 'Private attachment upload. Cross-company download is denied.' : 'None required by this inventory row.',
    validation_and_errors: 'ApiError code plus 401, 403, 422. period_locked when a financial period is closed.',
    design: design(row.audience, row.screenId),
    api_readiness: client ? 'API_READY' : (override?.status ?? 'PARTIAL'),
    blockers: override?.blockers ?? [],
    note: client
      ? 'No server operation. Client presentation only.'
      : (override?.note ?? 'V2.1 screen was not field-audited in Phase 9. A route elsewhere in the module is not enough to mark it ready.'),
  });
}

for (const screen of mobile) {
  const classified = classifyV22(screen);
  const asset = screen.design_asset ?? {};
  screens.push({
    screen_id: screen.id,
    name: screen.title_en,
    source: screen.change === 'new' ? 'v2.2_new' : 'v2.2_updated',
    kit_id: screen.kit_id,
    roles: { ...screen.roles, partner: 'none' },
    operation_ids: classified.operationIds,
    request_response_schemas: (screen.endpoints ?? []).map((endpoint) => `${endpoint.method} ${endpoint.path} (${endpoint.status})`),
    permissions: screen.permissions ?? [],
    entitlement: screen.entitlements ?? [],
    online_offline: screen.offline ?? 'unspecified',
    attachments: 'See the screen mapping. Private files stay private.',
    validation_and_errors: 'ApiError. Null amounts stay null. Money is a decimal string.',
    design: asset.status === 'v21_available'
      ? { light: asset.light, dark: asset.dark, png_status: 'v21_available' }
      : {
          png_status: 'missing',
          expected_path: asset.expected_path ?? null,
          nearest_v21_reference: asset.nearest_v21_reference ?? null,
        },
    api_readiness: classified.status,
    blockers: classified.blockers,
    note: classified.note,
  });
}

if (screens.length !== 176) {
  throw new Error(`Expected 176 unique screens, built ${screens.length}`);
}

const counts = screens.reduce((acc, screen) => {
  acc[screen.api_readiness] = (acc[screen.api_readiness] ?? 0) + 1;
  return acc;
}, {});

const document = {
  generated_for: 'Phase 9 mobile API readiness',
  openapi_version: '0.19.5',
  counts: {
    v21_csv: rows.length,
    v22_new: newCount,
    v22_updated: updatedCount,
    unique: screens.length,
    v22_png_generated: 0,
    by_status: counts,
  },
  partner_role: 'The mobile kit has owner, staff, driver, and shared audiences. Partner is not a separate mobile login.',
  screens,
};

writeFileSync(join(root, 'docs/mobile-screen-readiness.json'), `${JSON.stringify(document, null, 2)}\n`);

const lines = [
  '# Mobile screen API matrix',
  '',
  `Unique screens: **${screens.length}** (V2.1 CSV ${rows.length}, V2.2 new ${newCount}, V2.2 updated ${updatedCount}). V2.2 PNG files generated: **0**.`,
  '',
  'Partner is not a separate mobile login. Company screens are owner and staff. Driver screens are the assigned driver only.',
  '',
  'A screen is `API_READY` only when this phase checked the response fields or the screen has no server call. A route that merely exists stays `PARTIAL`.',
  '',
  '| Status | Count |',
  '|--------|------:|',
  ...Object.entries(counts).map(([status, count]) => `| ${status} | ${count} |`),
  '',
  '| Screen | Source | Readiness | Operations | Blockers | Design |',
  '|--------|--------|-----------|------------|----------|--------|',
];

for (const screen of screens) {
  const ops = screen.operation_ids.length ? screen.operation_ids.join(', ') : '—';
  const blockers = screen.blockers.length ? screen.blockers.join(', ') : '—';
  const designPath = screen.design.png_status === 'missing'
    ? `missing; nearest ${screen.design.nearest_v21_reference ?? 'none'}`
    : screen.design.light;
  lines.push(`| ${screen.screen_id} | ${screen.source} | ${screen.api_readiness} | ${ops} | ${blockers} | ${designPath} |`);
}

lines.push('', 'Full request, response, permission, entitlement, offline, attachment, and error fields are in `docs/mobile-screen-readiness.json`.');
lines.push('');
writeFileSync(join(root, 'docs/MOBILE_SCREEN_API_MATRIX.md'), lines.join('\n'));

console.log(JSON.stringify({ unique: screens.length, counts }, null, 2));
