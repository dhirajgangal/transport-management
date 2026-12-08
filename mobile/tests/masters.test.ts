/// <reference types="jest" />
import { classifyHttpError, shouldEndSession } from '@/api/errors';
import { resources } from '@/i18n/resources';
import {
  activeSharesValid,
  canManageMasters,
  compactPayload,
  masterListPath,
  masterMutationBlocked,
  readPageMeta,
  roleMayOpenMaster,
  sharePercentTotal,
  stripDriverRestricted,
} from '@/features/masters/contract';

describe('master contracts', () => {
  it('keeps English, Hindi and Gujarati keys aligned', () => {
    expect(leafKeys(resources.hi)).toEqual(leafKeys(resources.en));
    expect(leafKeys(resources.gu)).toEqual(leafKeys(resources.en));
  });
  it('builds a paged search without dropping a blank filter', () => {
    expect(masterListPath('/vehicles', { page: 2, search: ' GJ ', filters: { status: 'active', ownership_type: '' } })).toBe(
      '/vehicles?page=2&per_page=20&search=GJ&status=active',
    );
  });

  it('reads the API page meta', () => {
    expect(readPageMeta({ page: 3, last_page: 4, total: 61, per_page: 20 })).toEqual({ page: 3, lastPage: 4, total: 61 });
  });

  it('keeps decimal strings and drops empty inputs', () => {
    expect(compactPayload({ salary_amount: '1400.00', notes: '  ', name: 'Ravi' })).toEqual({
      salary_amount: '1400.00',
      name: 'Ravi',
    });
  });

  it('requires active shares of one type to total 100.00', () => {
    expect(sharePercentTotal(['60.00', '40.00'])).toBe('100.00');
    expect(activeSharesValid(['60.50', '39.50'], 'active')).toBe(true);
    expect(activeSharesValid(['60.00'], 'active')).toBe(false);
    expect(activeSharesValid(['60.00'], 'draft')).toBe(true);
  });

  it('does not queue a master change while offline', () => {
    expect(masterMutationBlocked(false)).toBe(true);
    expect(masterMutationBlocked(true)).toBe(false);
  });

  it('keeps drivers out of party and partner masters and strips financial fields', () => {
    expect(roleMayOpenMaster('driver', 'parties')).toBe(false);
    expect(roleMayOpenMaster('driver', 'partners')).toBe(false);
    expect(roleMayOpenMaster('driver', 'vehicles')).toBe(true);
    expect(roleMayOpenMaster('office_staff', 'parties')).toBe(true);
    expect(canManageMasters('driver', ['masters.manage'])).toBe(false);
    expect(canManageMasters('owner', ['masters.manage'])).toBe(true);
    expect(stripDriverRestricted({ name: 'Pump', credit_limit: '10.00', current_diesel_rate: '90.00' }, 'driver')).toEqual({
      name: 'Pump',
      current_diesel_rate: '90.00',
    });
  });

  it('does not end the session for validation or forbidden master responses', () => {
    const validation = classifyHttpError({
      status: 422,
      body: { message: 'Invalid', errors: { registration_number: ['Vehicle registration number already exists for this company.'] }, error: { details: { gstin: ['Invalid GSTIN format.'] } } },
    });
    expect(validation.kind).toBe('validation');
    expect(validation.fieldErrors.registration_number?.[0]).toContain('already exists');
    expect(validation.fieldErrors.gstin?.[0]).toContain('GSTIN');
    expect(shouldEndSession(validation)).toBe(false);
    const forbidden = classifyHttpError({ status: 403, body: { error: { code: 'forbidden', message: 'Not allowed.' } } });
    expect(shouldEndSession(forbidden)).toBe(false);
  });
});

function leafKeys(value: unknown, prefix = ''): string[] {
  if (typeof value !== 'object' || value === null) {
    return [prefix];
  }
  return Object.entries(value as Record<string, unknown>).flatMap(([key, child]) => leafKeys(child, prefix ? `${prefix}.${key}` : key));
}

test('the fuel pump form is one short screen without a diesel rate (UAT-013)', () => {
  const { masterByKind, visibleFields } = jest.requireActual<typeof import('@/features/masters/catalog')>('@/features/masters/catalog');
  const pump = masterByKind('fuel-pumps');
  expect(pump?.steps).toBeUndefined();
  for (const mode of ['create', 'edit'] as const) {
    const keys = visibleFields(pump!, mode, 'owner').map((field) => field.key);
    expect(keys).not.toContain('current_diesel_rate');
    expect(keys.slice(0, 3)).toEqual(['name', 'city', 'mobile']);
    // Everything after the three main fields is folded, except the status switch when editing.
    expect(keys.filter((key) => !pump!.more!.includes(key)).slice(3)).toEqual(mode === 'edit' ? ['status'] : []);
  }
});
