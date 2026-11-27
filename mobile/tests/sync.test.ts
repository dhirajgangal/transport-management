import { encryptionVerified, persistDecision } from '@/sync/encryption';
import {
  applyAcknowledgements,
  isAllowlisted,
  isOnlineOnly,
  nextCursorAfterCommit,
  orderForPush,
  resolutionAllowed,
  sameOperationRetry,
  stripUnauthorizedCache,
} from '@/sync/protocol';

describe('sync protocol 1.0', () => {
  it('queues trip children after the parent and refuses financial operations', () => {
    expect(isAllowlisted('trip.create')).toBe(true);
    expect(isOnlineOnly('salary.pay')).toBe(true);
    const ordered = orderForPush([
      { operation_uuid: 'child', operation_type: 'diesel.create', client_entity_uuid: null, depends_on_operation_uuid: 'parent', payload_json: '{}', state: 'blocked_dependency' },
      { operation_uuid: 'parent', operation_type: 'trip.create', client_entity_uuid: 'local-1', depends_on_operation_uuid: null, payload_json: '{}', state: 'pending' },
    ]);
    expect(ordered.map((row) => row.operation_uuid)).toEqual(['parent', 'child']);
  });

  it('keeps the same operation uuid after a lost acknowledgement', () => {
    const rows = applyAcknowledgements(
      [{ operation_uuid: 'op-1', operation_type: 'trip.create', client_entity_uuid: null, depends_on_operation_uuid: null, payload_json: '{}', state: 'pending' }],
      [{ operation_uuid: 'op-1', status: 'applied', replayed: true, server_entity_id: 9 }],
    );
    expect(rows[0]?.state).toBe('applied');
    expect(sameOperationRetry('op-1', 'op-1')).toBe(true);
  });

  it('does not advance the cursor when the local commit fails', () => {
    expect(nextCursorAfterCommit(false, '20')).toBeNull();
    expect(nextCursorAfterCommit(true, '20')).toBe('20');
  });

  it('requires review for a financial conflict and strips driver cache fields', () => {
    expect(resolutionAllowed(['review', 'discard'], 'discard', true)).toBe(false);
    expect(resolutionAllowed(['review'], 'review', true)).toBe(true);
    expect(stripUnauthorizedCache('driver', { freight_amount: '10.00', name: 'Trip' })).toEqual({ name: 'Trip' });
  });

  it('refuses plaintext persistence', () => {
    expect(encryptionVerified(null)).toBe(false);
    expect(encryptionVerified('4.6.1')).toBe(true);
    expect(persistDecision(false)).toBe('encryption_unavailable');
  });
});
