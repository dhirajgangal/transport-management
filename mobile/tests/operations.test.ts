/// <reference types="jest" />
import { readPageMeta, stripDriverRestricted } from '@/features/masters/contract';
import {
  advanceIsCashMovement,
  allowedTripTransitions,
  canReadCommercial,
  canReadProfit,
  clientUuidOrOmit,
  compensationQuoteBody,
  mileageCardsStaySeparate,
  mutationRefusedOffline,
  orderedLoads,
  privateAttachmentCacheNames,
  sharedCostCountedOnce,
  stripDriverTree,
  tripActionsForRole,
  tripCreateAssignment,
  tripEditable,
  tripListPath,
} from '@/features/operations/contract';

describe('trip operations', () => {
  it('follows the supported lifecycle and keeps verified trips closed', () => {
    expect(allowedTripTransitions('draft')).toEqual(['assigned', 'cancelled']);
    expect(allowedTripTransitions('assigned')).toEqual(['in_progress', 'cancelled']);
    expect(allowedTripTransitions('in_progress')).toEqual(['completed', 'cancelled']);
    expect(allowedTripTransitions('completed')).toEqual(['verified', 'cancelled']);
    expect(allowedTripTransitions('verified')).toEqual([]);
    expect(tripEditable('verified')).toBe(false);
    expect(tripEditable('cancelled')).toBe(false);
    expect(tripActionsForRole('completed', 'driver')).toEqual([]);
    expect(tripActionsForRole('assigned', 'driver')).toEqual(['start']);
    expect(tripActionsForRole('completed', 'owner')).toEqual(['verify', 'cancel']);
  });

  it('requires both vehicle and driver before the create API can assign', () => {
    expect(tripCreateAssignment('4', '')).toBe('both');
    expect(tripCreateAssignment('4', '9')).toBe('ok');
    expect(tripCreateAssignment('', '')).toBe('ok');
  });

  it('reads the full operations total instead of the loaded page length', () => {
    const meta = readPageMeta({ pagination: { current_page: 1, per_page: 1, total: 18, last_page: 18 } });
    expect(meta.total).toBe(18);
    expect(meta.total).not.toBe(1);
  });

  it('does not invent a trip search parameter', () => {
    expect(tripListPath({ page: 2, status: 'in_progress' })).toBe('/trips?page=2&per_page=20&status=in_progress');
    expect(tripListPath({ page: 1, status: 'all' }).includes('search')).toBe(false);
  });

  it('keeps ordered loads and counts a shared expense once', () => {
    expect(orderedLoads([{ sequence: 3, id: 'c' }, { sequence: 1, id: 'a' }, { sequence: 2, id: 'b' }]).map((row) => row.id)).toEqual(['a', 'b', 'c']);
    expect(sharedCostCountedOnce({ allocation_scope: 'trip', counted_once_in_trip_total: true })).toBe(true);
    expect(sharedCostCountedOnce({ allocation_scope: 'trip' })).toBe(true);
  });

  it('strips freight and settlement figures from a driver payload', () => {
    const stripped = stripDriverTree({
      trip_number: 'TP-1',
      freight_amount: '15000.00',
      loads: [{ sequence: 1, freight_amount: '4000.00', origin_name_snapshot: 'Amreli' }],
      reimbursement_payable_amount: '2500.00',
    }, 'driver') as { trip_number: string; loads: Record<string, unknown>[] };
    expect(stripped.trip_number).toBe('TP-1');
    expect(stripped).not.toHaveProperty('freight_amount');
    expect(stripped.loads[0]).not.toHaveProperty('freight_amount');
    expect(stripDriverRestricted({ profit_amount: '1.00', notes: 'ok' }, 'driver')).toEqual({ notes: 'ok' });
    expect(canReadCommercial(['trips.read.own'])).toBe(false);
    expect(canReadProfit(['reports.profit.read'])).toBe(true);
  });

  it('sends compensation dates and does not calculate the amount on the device', () => {
    expect(compensationQuoteBody({ driverId: '7', departure: '2026-11-23', returnDate: '2026-11-25' })).toEqual({
      driver_id: '7',
      departure_date: '2026-11-23',
      return_date: '2026-11-25',
    });
    expect(compensationQuoteBody({ driverId: '7', departure: '', returnDate: '2026-11-25' })).toBeNull();
    expect(JSON.stringify(compensationQuoteBody({ driverId: '7', departure: '2026-11-23', returnDate: '2026-11-25' }))).not.toContain('900');
    expect(JSON.stringify(compensationQuoteBody({ driverId: '7', departure: '2026-11-23', returnDate: '2026-11-25' }))).not.toContain('1400');
  });

  it('keeps mileage methods separate and classifies an advance as cash, not an expense', () => {
    expect(mileageCardsStaySeparate([
      { method: 'tank_balance' },
      { method: 'full_tank_to_full_tank' },
      { method: 'purchased_fuel_estimate' },
    ])).toBe(true);
    expect(mileageCardsStaySeparate([{ method: 'tank_balance' }, { method: 'tank_balance' }])).toBe(false);
    expect(advanceIsCashMovement('initial')).toBe(true);
    expect(advanceIsCashMovement('additional')).toBe(true);
    expect(advanceIsCashMovement('expense')).toBe(false);
  });

  it('refuses an offline mutation and keeps one idempotency uuid', () => {
    expect(mutationRefusedOffline(false)).toBe(true);
    expect(mutationRefusedOffline(true)).toBe(false);
    const key = '11111111-1111-4111-8111-111111111111';
    expect(clientUuidOrOmit(key)).toBe(key);
    expect(clientUuidOrOmit('not-a-uuid')).toBeUndefined();
  });

  it('removes only private attachment cache names', () => {
    expect(privateAttachmentCacheNames(['attachment-4', 'other.pdf', 'attachment-9'])).toEqual(['attachment-4', 'attachment-9']);
  });
});
