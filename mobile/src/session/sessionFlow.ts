import type { ClassifiedError } from '@/api/errors';
import { shouldEndSession } from '@/api/errors';
import type { AuthUser, Membership } from '@/api/types';
import { decideSession, type AppDestination, type SessionProbe } from '@/navigation/roles';
import { clearToken, readToken, writeToken, type KeyValueStore } from '@/security/memoryStore';

export type RestoreResult = {
  destination: AppDestination;
  endedSession: boolean;
  user: AuthUser | null;
  memberships: Membership[];
  active: Membership | null;
};

export async function restoreSession(input: {
  store: KeyValueStore;
  loadMe: () => Promise<{ user: AuthUser; memberships: Membership[]; active: Membership | null }>;
  classifyFailure: (error: unknown) => ClassifiedError;
}): Promise<RestoreResult> {
  const token = await readToken(input.store);
  if (!token) {
    return {
      destination: decideSession({ token: null, probe: 'none', memberships: [], active: null }),
      endedSession: false,
      user: null,
      memberships: [],
      active: null,
    };
  }
  try {
    const me = await input.loadMe();
    return {
      destination: decideSession({
        token,
        probe: 'ok',
        memberships: me.memberships,
        active: me.active,
      }),
      endedSession: false,
      user: me.user,
      memberships: me.memberships,
      active: me.active,
    };
  } catch (error) {
    const classified = input.classifyFailure(error);
    const endedSession = shouldEndSession(classified);
    if (endedSession) {
      await clearToken(input.store);
    }
    const probe: SessionProbe = classified.kind === 'unauthenticated' || classified.kind === 'account_inactive'
      ? 'unauthorized'
      : classified.kind === 'offline' || classified.kind === 'network' || classified.kind === 'timeout'
        ? 'offline'
        : 'error';
    return {
      destination: decideSession({
        token,
        probe,
        memberships: [],
        active: null,
      }),
      endedSession,
      user: null,
      memberships: [],
      active: null,
    };
  }
}

export async function persistLogin(store: KeyValueStore, token: string): Promise<void> {
  await writeToken(store, token);
}

export async function logoutSession(input: {
  store: KeyValueStore;
  revoke: () => Promise<void>;
  quarantine: () => Promise<void>;
}): Promise<void> {
  try {
    await input.revoke();
  } catch {
    // The token may already be expired. Local cleanup still continues.
  }
  await input.quarantine();
  await clearToken(input.store);
}
