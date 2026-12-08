/**
 * Which subscription features each screen needs. Mirrors the server's FeatureAccessRules: the
 * server refuses on its own, this only keeps the app from offering what it would refuse.
 */
const TRIPS = ['trips.manage'];
const DIESEL = ['diesel.manage'];
const EXPENSES = ['expenses.manage'];
const PARTIES = ['trips.manage', 'ledger.party', 'accounting.core'];
const PUMPS = ['diesel.manage', 'ledger.pump'];
const PARTNERS = ['capital.partners', 'distribution'];
const EXPENSE_SETUP = ['expenses.manage', 'accounting.core'];
export const ODOMETER_FEATURES = ['vehicles.manage', 'trips.manage', 'diesel.manage', 'mileage.trip'];
const BOOKS = ['accounting.core', 'ledger.party', 'ledger.pump', 'loans', 'cash_credit', 'capital.partners'];
const FASTAG = ['fastag', 'fastag.statement_import', 'fastag.multi_provider', 'fastag.sync.synthetic'];
const REPORTS = ['reports'];

/** The money reports the home and Accounts screens read, as the server's rules for them. */
export const REPORT_READS = {
  receivables: ['reports', 'ledger.party'],
  payables: ['reports', 'ledger.pump'],
  unallocated: ['reports', 'ledger.party', 'ledger.pump'],
  cashFlow: REPORTS,
};

export type EntitlementState = { mode?: string; allows_operational_access?: boolean; feature_codes?: string[] };

/** Null means nothing is held back here: not under enforcement, not known yet, or locked (handled elsewhere). */
export function heldFeatures(state: EntitlementState | null | undefined): string[] | null {
  return state?.mode === 'enforced' && state.allows_operational_access && state.feature_codes ? state.feature_codes : null;
}

export const holdsAny = (held: string[] | null, codes: string[]): boolean => held === null || codes.some((code) => held.includes(code));

const SINGLE: Record<string, string[]> = {
  vehicles: ['vehicles.manage'],
  drivers: ['drivers.manage'],
  trips: TRIPS,
  parties: PARTIES,
  fuel: PUMPS,
  partners: PARTNERS,
  diesel: DIESEL,
  expenses: EXPENSES,
};

const MASTER_KINDS: Record<string, string[]> = {
  'vehicle-types': ['vehicles.manage'],
  'vehicle-groups': ['vehicles.manage'],
  'expense-categories': EXPENSE_SETUP,
  locations: TRIPS,
  routes: TRIPS,
  materials: TRIPS,
};

const ENTRY_KINDS: Record<string, string[]> = {
  receipt: ['ledger.party', 'accounting.core'],
  payment: ['ledger.pump', 'accounting.core'],
  transfer: BOOKS,
  fixed: EXPENSE_SETUP,
  loan: ['loans'],
  'cash-credit': ['cash_credit'],
  capital: ['capital.partners'],
  fastag: FASTAG,
  recharge: FASTAG,
  toll: FASTAG,
  aggregate: FASTAG,
};

const OFFLINE_ACTIONS: Record<string, string[]> = {
  newTrip: TRIPS,
  load: TRIPS,
  diesel: DIESEL,
  expense: EXPENSES,
  odometer: ODOMETER_FEATURES,
};

/** Every group must be met by at least one of its codes. An empty list needs nothing. */
export function featuresForScreen(path: string, params: Record<string, unknown> = {}): string[][] {
  const [pathname = '', search = ''] = path.split('?');
  const query: Record<string, unknown> = { ...params, ...Object.fromEntries(search.split('&').filter(Boolean).map((pair) => pair.split('='))) };
  const parts = pathname.split('/').filter((part) => part && !part.startsWith('('));
  const [area = '', second = ''] = parts;
  const last = parts[parts.length - 1];
  const one = (codes: string[] | undefined): string[][] => (codes ? [codes] : []);

  if (area === 'sync' && second === 'new') return [['sync.offline'], ...one(OFFLINE_ACTIONS[String(query.type)])];
  if (area === 'masters') return last === 'new' || last === 'edit' ? one(MASTER_KINDS[second]) : [];
  if (area === 'accounts') {
    if (second === 'entry') return one(ENTRY_KINDS[String(query.kind)]);
    if (second === 'opening-balance') return [['ledger.party', 'ledger.pump']];
    if (second === 'online-toll') return [EXPENSE_SETUP];
    if (second === 'reports' || second === 'report' || second === 'fastag-tolls') return [REPORTS];
    if (second === 'outstanding') return [query.side === 'payable' ? REPORT_READS.payables : REPORT_READS.receivables];
    if (second === 'unallocated') return [REPORT_READS.unallocated];
    return [];
  }
  return last === 'new' || last === 'edit' ? one(SINGLE[area]) : [];
}

export const screenAllowed = (held: string[] | null, path: string, params?: Record<string, unknown>): boolean =>
  featuresForScreen(path, params).every((codes) => holdsAny(held, codes));

/** Money already owed may still be collected or paid; the server decides, so these forms stay open. */
export const screenBlocked = (held: string[] | null, path: string, params: Record<string, unknown> = {}): boolean =>
  !(path.includes('accounts/entry') && (params.kind === 'receipt' || params.kind === 'payment')) && !screenAllowed(held, path, params);
