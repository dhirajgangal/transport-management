/// <reference types="jest" />
/** Load payloads, stop replay paths and advance totals. Not a device test. */
import { advanceTotalsByMode } from '@/features/operations/advanceSummary';
import { changedFields, placeFields } from '@/features/operations/places';
import { transitionIdentity } from '@/session/identityBoundary';
import { createOperationIntent } from '@/session/operationIntent';

let mockKey = 0;
jest.mock('expo', () => ({ uuid: { v4: () => `key-${(mockKey += 1)}` } }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn() }));

describe('advance totals', () => {
  it('adds cash and online separately in whole paise', () => {
    expect(advanceTotalsByMode([
      { amount: '0.10', payment_mode: 'cash' },
      { amount: '0.20', payment_mode: 'cash' },
      { amount: '5000.00', payment_mode: 'online' },
      { amount: '9.00', payment_mode: 'cash', status: 'reversed' },
    ])).toEqual([{ mode: 'cash', amount: '0.30' }, { mode: 'online', amount: '5000.00' }]);
  });
});

describe('load and stop fields', () => {
  it('prefers a saved place over a typed name', () => {
    expect(placeFields('origin_location_id', 'origin_name_snapshot', '4', 'Old')).toEqual({ origin_location_id: '4' });
    expect(placeFields('origin_location_id', 'origin_name_snapshot', '', ' Deesa ')).toEqual({ origin_name_snapshot: 'Deesa' });
  });

  it('sends only what an edit changed', () => {
    expect(changedFields({ party_id: '2', freight_amount: '100.00' }, { party_id: 2, freight_amount: '90.00' })).toEqual({ freight_amount: '100.00' });
  });
});

describe('retry after a refusal', () => {
  const run = async (failures: unknown[]) => {
    transitionIdentity({ userId: 7, companyId: 2 });
    const submit = createOperationIntent();
    const keys: string[] = [];
    for (const failure of [...failures, null]) {
      await submit('/trips', '{}', true, async (key) => {
        keys.push(key);
        if (failure) throw failure;
      }).catch(() => undefined);
    }
    return keys;
  };

  it('uses a new key after a 422, because the server keeps the refusal under the old one', async () => {
    const [first, second] = await run([{ status: 422 }]);
    expect(second).not.toBe(first);
  });

  it('keeps the key once an attempt went unanswered, even if the retry is refused', async () => {
    expect(new Set(await run([new TypeError('lost'), { status: 422 }])).size).toBe(1);
  });
});
