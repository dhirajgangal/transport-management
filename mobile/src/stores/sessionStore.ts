import { trackingFlag } from '@/gps/queue';
import { create } from 'zustand';

import { usePreferenceStore } from '@/stores/preferenceStore';

import { getMe, login as loginRequest, logout as logoutRequest, pinLogin as pinLoginRequest, selectMembership, updatePreferences } from '@/api/auth';
import type { ClassifiedError } from '@/api/errors';
import { classifyHttpError, shouldEndSession } from '@/api/errors';
import type { AuthUser, Membership, MobileLoginData, PinCompany } from '@/api/types';
import { createOfflineRepository } from '@/database/repository';
import { appDatabaseExecutor } from '@/database/client';
import type { AppDestination } from '@/navigation/roles';
import { isKnownRole } from '@/navigation/roles';
import { clearToken } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';
import { clearPrivateAttachmentCache } from '@/features/documents/privateFile';
import {
  appQueryClient,
  isCurrentGeneration,
  isProtectedWorkPaused,
  pauseProtectedWork,
  releaseProtectedWork,
  runExclusive,
  setSessionExpiryHandler,
  transitionIdentity,
} from '@/session/identityBoundary';
import { readOfflineSession, saveOfflineSession } from '@/session/offlineSession';
import { persistLogin, restoreSession } from '@/session/sessionFlow';
import { api } from '@/api/runtime';

type SessionState = {
  booting: boolean;
  /** False while the company header and the visible company are being changed together. */
  sessionCoherent: boolean;
  destination: AppDestination;
  user: AuthUser | null;
  memberships: Membership[];
  active: Membership | null;
  restore: () => Promise<void>;
  signIn: (login: string, password: string, deviceUuid: string, platform: string) => Promise<void>;
  /**
   * Null once signed in. Otherwise the next step: choose a company (the number and PIN open more than
   * one), or enter the code emailed to an owner on a new phone.
   */
  signInWithPin: (input: { mobile: string; pin: string; companyId?: number; emailCode?: string; deviceUuid: string; platform: string }) => Promise<{ companies: PinCompany[] } | { emailHint: string } | null>;
  /** The owner has a PIN of their own. */
  hasPin: boolean;
  /** Someone still on email and password is asked to set a PIN. */
  pinSetupRequired: boolean;
  /** Closes that question, with or without a PIN set. */
  finishPinSetup: (saved: boolean) => Promise<void>;
  /** A PIN sign-in has no password to change. */
  pinSession: boolean;
  chooseCompany: (companyId: number) => Promise<void>;
  signOut: () => Promise<void>;
  applyUser: (user: AuthUser) => void;
  /** True while running on the stored sign-in because the server could not be reached. */
  offlineSession: boolean;
  /** Confirms a stored sign-in with the server. False while it cannot be confirmed. */
  revalidate: () => Promise<boolean>;
};

function hideTenantData(): void {
  appQueryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== 'public' });
}

export function quarantinePendingSql(userId: number, companyId: number): { sql: string; params: number[] }[] {
  return [
    {
      sql: 'UPDATE pending_operations SET quarantined = 1 WHERE user_id = ? AND company_id = ?',
      params: [userId, companyId],
    },
    {
      sql: 'UPDATE pending_attachments SET quarantined = 1 WHERE user_id = ? AND company_id = ?',
      params: [userId, companyId],
    },
  ];
}

async function reactivatePending(userId: number, companyId: number): Promise<void> {
  const executor = appDatabaseExecutor();
  if (!executor) {
    return;
  }
  await createOfflineRepository(executor).activateCompany(userId, companyId);
}

async function quarantinePending(userId: number, companyId: number): Promise<void> {
  const executor = appDatabaseExecutor();
  if (!executor) {
    return;
  }
  for (const statement of quarantinePendingSql(userId, companyId)) {
    await executor.run(statement.sql, statement.params);
  }
}

async function finishWithMemberships(
  set: (partial: Partial<SessionState>) => void,
  user: AuthUser,
  memberships: Membership[],
  active: Membership | null,
): Promise<void> {
  const picked = usePreferenceStore.getState().deviceLocale;
  if (picked) user = { ...user, locale: picked };
  let resolved = active;
  if (!resolved && memberships.length === 1 && isKnownRole(memberships[0].role)) {
    const selected = await selectMembership(api, memberships[0].company.id);
    resolved = selected.data.membership;
  }
  pauseProtectedWork();
  try {
    hideTenantData();
    transitionIdentity({
      userId: user.id,
      companyId: resolved?.company.id ?? null,
    });
    if (resolved) {
      await reactivatePending(user.id, resolved.company.id);
    }
    const destination: AppDestination = !resolved
      ? memberships.length > 1
        ? 'companies'
        : 'denied'
      : isKnownRole(resolved.role)
        ? 'home'
        : 'denied';
    set({
      booting: false,
      sessionCoherent: true,
      user,
      memberships,
      active: resolved,
      destination,
      offlineSession: false,
    });
    // Screens mount as soon as the session is published. Release before awaiting anything, or
    // their first requests are refused as "identity changed" and, with no retry, stay failed.
    releaseProtectedWork();
    await saveOfflineSession(resolved ? { user, memberships, active: resolved } : null).catch(() => undefined);
  } finally {
    releaseProtectedWork();
  }
}

/** Location sharing never outlives the identity it was started under. Failure must not block sign-out. */
async function endTracking(reason: 'logout' | 'company_switch', tellServer: boolean): Promise<void> {
  try {
    // A lazy require, not import(), so the tests can run this path too.
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    const tracking = require('@/gps/tracking') as typeof import('@/gps/tracking');
    await (tellServer ? tracking.stopTracking(reason, true) : tracking.stopCollecting());
  } catch {
    // The background task also refuses to record for anyone else.
  }
}

async function endAuthenticatedSession(input: {
  destination: 'login' | 'expired';
  revoke?: boolean;
  userId: number | null;
  companyId: number | null;
}): Promise<void> {
  if (trackingFlag.active) await endTracking('logout', input.revoke === true);
  useSessionStore.setState({ sessionCoherent: false });
  pauseProtectedWork();
  try {
    hideTenantData();
    transitionIdentity({ userId: null, companyId: null });
    await clearPrivateAttachmentCache();
    await saveOfflineSession(null).catch(() => undefined);
    if (input.userId !== null && input.companyId !== null) {
      await quarantinePending(input.userId, input.companyId);
    }
    if (input.revoke) {
      try {
        await logoutRequest(api);
      } catch {
        // Token may already be invalid. Local cleanup continues.
      }
    }
    await clearToken(secureStore);
    useSessionStore.setState({
      user: null,
      memberships: [],
      active: null,
      destination: input.destination,
      booting: false,
      sessionCoherent: true,
    });
  } finally {
    releaseProtectedWork();
  }
}

setSessionExpiryHandler((generation) => {
  void runExclusive(async () => {
    if (!isCurrentGeneration(generation)) {
      return;
    }
    const state = useSessionStore.getState();
    if (!state.user) {
      return;
    }
    await endAuthenticatedSession({
      destination: 'expired',
      revoke: false,
      userId: state.user.id,
      companyId: state.active?.company.id ?? null,
    });
  });
});

function pinState(data: { pin_session?: boolean; has_pin?: boolean; pin_setup_required?: boolean }) {
  return { pinSession: data.pin_session === true, hasPin: data.has_pin === true, pinSetupRequired: data.pin_setup_required === true };
}

/** Puts away whoever was signed in, then stores the new sign-in. */
async function replaceSession(request: () => Promise<MobileLoginData>): Promise<void> {
  const set = (partial: Partial<SessionState>) => useSessionStore.setState(partial);
  const get = () => useSessionStore.getState();
  await runExclusive(async () => {
    const previousUser = get().user;
    const previousCompany = get().active?.company.id ?? null;
    if (previousUser) {
      set({ sessionCoherent: false });
      pauseProtectedWork();
      try {
        hideTenantData();
        transitionIdentity({ userId: null, companyId: null });
        await clearPrivateAttachmentCache();
        if (previousCompany !== null) {
          await quarantinePending(previousUser.id, previousCompany);
        }
        set({ user: null, memberships: [], active: null });
      } catch (error) {
        releaseProtectedWork();
        set({ sessionCoherent: true });
        throw error;
      }
    }
    try {
      const data = await request();
      await persistLogin(secureStore, data.token);
      set(pinState(data));
      await finishWithMemberships(set, data.user, data.memberships, null);
    } catch (error) {
      if (isProtectedWorkPaused()) {
        releaseProtectedWork();
      }
      if (!get().sessionCoherent) {
        set({ sessionCoherent: true });
      }
      throw error;
    }
  });
}

export const useSessionStore = create<SessionState>((set, get) => ({
  booting: true,
  sessionCoherent: true,
  destination: 'login',
  user: null,
  memberships: [],
  active: null,
  offlineSession: false,
  pinSession: false,
  hasPin: false,
  pinSetupRequired: false,
  async finishPinSetup(saved) {
    if (!saved) {
      set({ pinSetupRequired: false });
      return;
    }
    // The same session now works with a PIN, in the company on screen only. Nothing is signed out,
    // so work waiting on this phone stays where it is.
    set({ pinSetupRequired: false, pinSession: true });
    try {
      const me = (await getMe(api)).data;
      const { user, active } = get();
      set({ ...pinState(me), memberships: me.memberships });
      if (user && active) await saveOfflineSession({ user, memberships: me.memberships, active });
    } catch {
      // The next start reads it again.
    }
  },
  async revalidate() {
    if (!get().offlineSession) return true;
    try {
      const me = await getMe(api);
      await runExclusive(async () => {
        if (get().offlineSession) {
          set(pinState(me.data));
          await finishWithMemberships(set, me.data.user, me.data.memberships, me.data.active_membership);
        }
      });
      return true;
    } catch {
      // A rejected token already ends the session through the API client.
      return false;
    }
  },
  applyUser(user) {
    const picked = usePreferenceStore.getState().deviceLocale;
    set({ user: picked ? { ...user, locale: picked } : user });
  },
  async restore() {
    set({ booting: true });
    try {
      const result = await restoreSession({
        store: secureStore,
        loadMe: async () => {
          const me = await getMe(api);
          set(pinState(me.data));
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
        transitionIdentity({ userId: null, companyId: null });
        set({ booting: false, sessionCoherent: true, destination: result.destination, user: null, memberships: [], active: null });
        return;
      }
      if (result.destination === 'offline') {
        const cached = await readOfflineSession().catch(() => null);
        if (cached && isKnownRole(cached.active.role)) {
          pauseProtectedWork();
          try {
            transitionIdentity({ userId: cached.user.id, companyId: cached.active.company.id });
            await reactivatePending(cached.user.id, cached.active.company.id);
            const picked = usePreferenceStore.getState().deviceLocale;
            set({ booting: false, sessionCoherent: true, destination: 'home', offlineSession: true, ...cached, user: picked ? { ...cached.user, locale: picked } : cached.user });
          } finally {
            releaseProtectedWork();
          }
          return;
        }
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
        await endAuthenticatedSession({
          destination: 'expired',
          revoke: false,
          userId: get().user?.id ?? null,
          companyId: get().active?.company.id ?? null,
        });
        return;
      }
      set({ booting: false, destination: 'error' });
    }
  },
  async signIn(login, password, deviceUuid, platform) {
    await replaceSession(async () => (await loginRequest(api, {
      login,
      password,
      device_uuid: deviceUuid,
      device_name: 'TransportPro',
      platform,
    })).data);
  },
  async signInWithPin({ mobile, pin, companyId, emailCode, deviceUuid, platform }) {
    const response = await pinLoginRequest(api, {
      mobile,
      pin,
      company_id: companyId,
      email_code: emailCode,
      device_uuid: deviceUuid,
      device_name: 'TransportPro',
      platform,
    });
    const data = response.data;
    if ('choose_company' in data) return { companies: data.choose_company };
    if ('verify_device' in data) return { emailHint: data.verify_device.email_hint };
    await replaceSession(async () => data);
    return null;
  },
  async chooseCompany(companyId) {
    await runExclusive(async () => {
      const user = get().user;
      if (!user) {
        throw classifyHttpError({
          status: 401,
          body: { error: { code: 'unauthenticated', message: 'Not signed in.' } },
        });
      }
      const previousCompanyId = get().active?.company.id ?? null;
      // Before the session is marked incoherent: tracking can only tell the server while it
      // still knows who is signed in.
      if (trackingFlag.active) await endTracking('company_switch', true);
      set({ sessionCoherent: false });
      hideTenantData();
      pauseProtectedWork();
      let committed = false;
      try {
        const selected = await selectMembership(api, companyId);
        const membership = selected.data.membership;
        if (!membership) {
          transitionIdentity({ userId: user.id, companyId: null });
          committed = true;
          set({ destination: 'denied', active: null, sessionCoherent: true });
          return;
        }
        if (previousCompanyId !== membership.company.id) {
          await clearPrivateAttachmentCache();
          await reactivatePending(user.id, membership.company.id);
        }
        transitionIdentity({ userId: user.id, companyId: membership.company.id });
        committed = true;
        set({
          active: membership,
          destination: isKnownRole(membership.role) ? 'home' : 'denied',
          sessionCoherent: true,
          offlineSession: false,
        });
        releaseProtectedWork();
        await saveOfflineSession(isKnownRole(membership.role) ? { user, memberships: get().memberships, active: membership } : null).catch(() => undefined);
      } catch (error) {
        if (!committed) {
          set({ sessionCoherent: true });
        }
        throw error;
      } finally {
        releaseProtectedWork();
      }
    });
  },
  async signOut() {
    await runExclusive(async () => {
      const user = get().user;
      const companyId = get().active?.company.id ?? null;
      await endAuthenticatedSession({
        destination: 'login',
        revoke: true,
        userId: user?.id ?? null,
        companyId,
      });
    });
  },
}));

export async function syncPreference(body: { locale?: string; preferred_theme?: string }): Promise<void> {
  try {
    const updated = await updatePreferences(api, body);
    useSessionStore.getState().applyUser(updated.data.user);
  } catch (error) {
    if (isClassified(error) && shouldEndSession(error)) {
      // Client already reported session expiry with generation protection.
      return;
    }
  }
}

function isClassified(error: unknown): error is ClassifiedError {
  return typeof error === 'object' && error !== null && 'kind' in error && 'code' in error;
}
