import type { AuthUser, Membership } from '@/api/types';
import { appDatabaseExecutor, openAppDatabase } from '@/database/client';

/** The last verified sign-in, kept only in the encrypted database so the app can start without a connection. */
export type CachedSession = { user: AuthUser; memberships: Membership[]; active: Membership };

export async function saveOfflineSession(session: CachedSession | null): Promise<void> {
  await openAppDatabase();
  const db = appDatabaseExecutor();
  if (!db) return;
  if (!session) {
    await db.run('DELETE FROM session_cache');
    return;
  }
  await db.run('INSERT OR REPLACE INTO session_cache (id, json) VALUES (1, ?)', [JSON.stringify(session)]);
}

export async function readOfflineSession(): Promise<CachedSession | null> {
  await openAppDatabase();
  const db = appDatabaseExecutor();
  if (!db) return null;
  const rows = await db.all<{ json: string }>('SELECT json FROM session_cache WHERE id = 1');
  return rows[0] ? (JSON.parse(rows[0].json) as CachedSession) : null;
}
