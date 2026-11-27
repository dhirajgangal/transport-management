import { create } from 'zustand';

import { getMe, login as loginRequest, logout as logoutRequest, selectMembership, updatePreferences } from '@/api/auth';
import { setActiveCompanyId } from '@/api/companyContext';
import type { ClassifiedError } from '@/api/errors';
import { classifyHttpError, shouldEndSession } from '@/api/errors';
import type { AuthUser, Membership } from '@/api/types';
import { createOfflineRepository } from '@/database/repository';
import { appDatabaseExecutor } from '@/database/client';
import type { AppDestination } from '@/navigation/roles';
import { isKnownRole } from '@/navigation/roles';
import { clearToken } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';
import { clearPrivateAttachmentCache } from '@/features/documents/privateFile';
import { logoutSession, persistLogin, restoreSession } from '@/session/sessionFlow';
import { api } from '@/api/runtime';

type SessionState = {
  booting: boolean;
  destination: AppDestination;
  user: AuthUser | null;
  memberships: Membership[];
  active: Membership | null;
  restore: () => Promise<void>;
  signIn: (login: string, password: string, deviceUuid: string, platform: string) => Promise<void>;
  chooseCompany: (companyId: number) => Promise<void>;
  signOut: () => Promise<void>;
  applyUser: (user: AuthUser) => void;
};

function applyActive(membership: Membership | null): void {
  setActiveCompanyId(membership?.company.id ?? null);
}

async function finishWithMemberships(
  set: (partial: Partial<SessionState>) => void,
  user: AuthUser,
  memberships: Membership[],
  active: Membership | null,
): Promise<void> {
  let resolved = active;
  if (!resolved && memberships.length === 1 && isKnownRole(memberships[0].role)) {
    const selected = await selectMembership(api, memberships[0].company.id);
    resolved = selected.data.membership;
  }
  applyActive(resolved);
  const destination: AppDestination = !resolved
    ? memberships.length > 1
      ? 'companies'
      : 'denied'
    : isKnownRole(resolved.role)
      ? 'home'
      : 'denied';
  set({
    booting: false,
    user,
    memberships,
    active: resolved,
    destination,
  });
}

export const useSessionStore = create<SessionState>((set, get) => ({
  booting: true,
  destination: 'login',
  user: null,
  memberships: [],
  active: null,
  applyUser(user) {
    set({ user });
  },
  async restore() {
    set({ booting: true });
    try {
      const result = await restoreSession({
        store: secureStore,
        loadMe: async () => {
          const me = await getMe(api);
          return {
            user: me.data.user,
            memberships: me.data.memberships,
            active: me.data.active_membership,
          };
        },
        classifyFailure: (error) =>
          isClassified(error)
            ? error
            : classifyHttpError({ status: null, body: null, networkFailure: true }),
      });
      if (result.destination === 'login' || result.destination === 'expired') {
        applyActive(null);
        set({ booting: false, destination: result.destination, user: null, memberships: [], active: null });
        return;
      }
      if (result.destination === 'offline' || result.destination === 'error') {
        set({ booting: false, destination: result.destination });
        return;
      }
      if (!result.user) {
        set({ booting: false, destination: 'error' });
        return;
      }
      await finishWithMemberships(set, result.user, result.memberships, result.active);
    } catch (error) {
      if (isClassified(error) && shouldEndSession(error)) {
        await clearToken(secureStore);
        applyActive(null);
        set({ booting: false, destination: 'expired', user: null, memberships: [], active: null });
        return;
      }
      set({ booting: false, destination: 'error' });
    }
  },
  async signIn(login, password, deviceUuid, platform) {
    const response = await loginRequest(api, {
      login,
      password,
      device_uuid: deviceUuid,
      device_name: 'TransportPro',
      platform,
    });
    await persistLogin(secureStore, response.data.token);
    await finishWithMemberships(set, response.data.user, response.data.memberships, null);
  },
  async chooseCompany(companyId) {
    const previous = get().active?.company.id ?? null;
    if (previous !== null && previous !== companyId && get().user) {
      await clearPrivateAttachmentCache();
      const executor = appDatabaseExecutor();
      if (executor) {
        await createOfflineRepository(executor).activateCompany(get().user!.id, companyId);
      }
    }
    const selected = await selectMembership(api, companyId);
    const membership = selected.data.membership;
    if (!membership) {
      set({ destination: 'denied', active: null });
      return;
    }
    applyActive(membership);
    set({
      active: membership,
      destination: isKnownRole(membership.role) ? 'home' : 'denied',
    });
  },
  async signOut() {
    const user = get().user;
    const companyId = get().active?.company.id ?? null;
    await logoutSession({
      store: secureStore,
      revoke: async () => {
        await logoutRequest(api);
      },
      quarantine: async () => {
        await clearPrivateAttachmentCache();
        const executor = appDatabaseExecutor();
        if (!executor || !user || companyId === null) {
          return;
        }
        await executor.run(
          'UPDATE pending_operations SET quarantined = 1 WHERE user_id = ? AND company_id = ?',
          [user.id, companyId],
        );
        await executor.run(
          'UPDATE pending_attachments SET quarantined = 1 WHERE user_id = ? AND company_id = ?',
          [user.id, companyId],
        );
      },
    });
    applyActive(null);
    set({ user: null, memberships: [], active: null, destination: 'login', booting: false });
  },
}));

export async function syncPreference(body: { locale?: string; preferred_theme?: string }): Promise<void> {
  try {
    const updated = await updatePreferences(api, body);
    useSessionStore.getState().applyUser(updated.data.user);
  } catch (error) {
    if (isClassified(error) && shouldEndSession(error)) {
      await clearToken(secureStore);
      setActiveCompanyId(null);
      useSessionStore.setState({
        user: null,
        memberships: [],
        active: null,
        destination: 'expired',
        booting: false,
      });
    }
  }
}

function isClassified(error: unknown): error is ClassifiedError {
  return typeof error === 'object' && error !== null && 'kind' in error && 'code' in error;
}
