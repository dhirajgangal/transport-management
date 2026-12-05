import type { PageMeta } from '@/api/client';

/** Fields the API strips from driver responses. The client drops them again if a payload still contains them. */
export const DRIVER_RESTRICTED_FIELDS = [
  'freight_amount',
  'freight',
  'advance_amount',
  'profit',
  'profit_amount',
  'contribution_amount',
  'party_balance',
  'pump_balance',
  'partner_distribution',
  'distribution_run',
  'distribution_scheme',
  'beneficiary_totals',
  'revenue',
  'net_profit',
  'salary_amount',
  'salary_type',
  'credit_limit',
  'opening_balance',
  'opening_payable_balance',
  'opening_balance_type',
  'opening_balance_date',
  'share_percent',
  'ownership_percent',
  'total_advance_amount',
  'reimbursement_payable_amount',
  'outstanding_amount',
] as const;

const restricted = new Set<string>(DRIVER_RESTRICTED_FIELDS);

const driverMasters = new Set(['vehicles', 'drivers', 'fuel-pumps', 'expirations']);

export function roleMayOpenMaster(role: string, kind: string): boolean {
  if (role === 'owner' || role === 'office_staff') {
    return true;
  }
  return role === 'driver' && driverMasters.has(kind);
}

export function canManageMasters(role: string, permissions: string[]): boolean {
  return role !== 'driver' && permissions.includes('masters.manage');
}

export function masterMutationBlocked(online: boolean): boolean {
  return !online;
}

export function stripDriverRestricted(record: Record<string, unknown>, role: string): Record<string, unknown> {
  if (role !== 'driver') {
    return record;
  }
  const next: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(record)) {
    if (!restricted.has(key)) {
      next[key] = value;
    }
  }
  return next;
}

export function masterListPath(
  base: string,
  input: { page: number; perPage?: number; search?: string; filters?: Record<string, string> },
): string {
  const params = new URLSearchParams();
  params.set('page', String(input.page));
  params.set('per_page', String(input.perPage ?? 20));
  const search = input.search?.trim();
  if (search) {
    params.set('search', search);
  }
  for (const [key, value] of Object.entries(input.filters ?? {})) {
    if (value.trim() !== '') {
      params.set(key, value);
    }
  }
  return `${base}?${params.toString()}`;
}

export function readPageMeta(meta: PageMeta | null): { page: number; lastPage: number; total: number | null } {
  const nested = meta?.pagination;
  const page = nested?.current_page ?? meta?.page ?? meta?.current_page ?? 1;
  const lastPage = nested?.last_page ?? meta?.last_page ?? page;
  const nestedTotal = nested?.total;
  const flatTotal = meta?.total;
  const total = typeof nestedTotal === 'number' ? nestedTotal : typeof flatTotal === 'number' ? flatTotal : null;
  return { page, lastPage, total };
}

export function asRecord(value: unknown): Record<string, unknown> | null {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return null;
  }
  return value as Record<string, unknown>;
}

export function collectionOf(data: Record<string, unknown>, key: string): Record<string, unknown>[] {
  const raw = data[key];
  if (!Array.isArray(raw)) {
    return [];
  }
  return raw.flatMap((item) => {
    const record = asRecord(item);
    return record && typeof record.id === 'number' ? [record] : [];
  });
}

export function compactPayload(input: Record<string, string>): Record<string, string> {
  const payload: Record<string, string> = {};
  for (const [key, value] of Object.entries(input)) {
    const trimmed = value.trim();
    if (trimmed !== '') {
      payload[key] = trimmed;
    }
  }
  return payload;
}

/**
 * An edit sends `null` for a stored value the user emptied; leaving the key out would keep it.
 * Fields the server cannot store empty are never nulled.
 */
export function editPayload(
  values: Record<string, string>,
  stored: Record<string, string>,
  fields: { key: string; required?: boolean; keep?: boolean }[],
): Record<string, string | null> {
  const payload: Record<string, string | null> = compactPayload(values);
  for (const field of fields) {
    if (!field.required && !field.keep && (stored[field.key] ?? '') !== '' && (values[field.key] ?? '').trim() === '') {
      payload[field.key] = null;
    }
  }
  return payload;
}

const FORMATS: { match: RegExp; test: RegExp; message: string }[] = [
  { match: /(^|_)mobile$/, test: /^\+?[0-9][0-9 -]{6,18}$/, message: 'validation.mobile' },
  { match: /^email$/, test: /^[^\s@]+@[^\s@]+\.[^\s@]+$/, message: 'validation.email' },
  { match: /^gstin$/, test: /^[0-9A-Za-z]{15}$/, message: 'validation.gstin' },
  { match: /^manufacturing_year$/, test: /^(19[5-9]\d|20\d\d|2100)$/, message: 'validation.year' },
  { match: /^payment_terms_days$/, test: /^\d+$/, message: 'validation.number' },
  { match: /^opening_(payable_)?balance$/, test: /^-?\d+(\.\d+)?$/, message: 'validation.number' },
  { match: /(_amount|_limit|_capacity|_odometer|_km|_rate)$/, test: /^\d+(\.\d+)?$/, message: 'validation.number' },
];

/** The translation key for a value the server would reject, or null. Empty values are checked elsewhere. */
export function fieldFormatError(key: string, value: string): string | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  const format = FORMATS.find((item) => item.match.test(key));
  return format && !format.test.test(trimmed) ? format.message : null;
}

/** Active partnership shares of one type must total exactly 100.00. Ownership and profit are separate. */
export function sharePercentTotal(values: string[]): string | null {
  let cents = 0;
  for (const value of values) {
    const trimmed = value.trim();
    if (!/^\d+(\.\d+)?$/.test(trimmed)) {
      return null;
    }
    const [whole, fraction = ''] = trimmed.split('.');
    const frac = `${fraction}00`.slice(0, 2);
    cents += Number(whole) * 100 + Number(frac);
  }
  const whole = Math.floor(cents / 100);
  const frac = String(cents % 100).padStart(2, '0');
  return `${whole}.${frac}`;
}

export function activeSharesValid(values: string[], status: string): boolean {
  if (status !== 'active') {
    return values.every((value) => sharePercentTotal([value]) !== null);
  }
  return sharePercentTotal(values) === '100.00';
}
