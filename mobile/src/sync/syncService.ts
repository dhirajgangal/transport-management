import { databaseEncryptionVerified } from '@/database/client';

export const SYNC_PROTOCOL_VERSION = '1.0';

export type SyncEngineStatus = {
  enabled: boolean;
  protocolVersion: typeof SYNC_PROTOCOL_VERSION;
  automaticOperationalSync: boolean;
  deletesPendingOnExpiry: false;
  persistence: 'encrypted' | 'blocked_until_encryption';
};

export function syncEngineStatus(): SyncEngineStatus {
  const encrypted = databaseEncryptionVerified();
  return {
    enabled: encrypted,
    protocolVersion: SYNC_PROTOCOL_VERSION,
    automaticOperationalSync: encrypted,
    deletesPendingOnExpiry: false,
    persistence: encrypted ? 'encrypted' : 'blocked_until_encryption',
  };
}
