/// <reference types="jest" />
import { selectMembership } from '@/api/auth';
import { getActiveCompanyId } from '@/api/companyContext';
import { createApiClient } from '@/api/client';
import type { AuthUser, Membership } from '@/api/types';
import {
  currentIdentity,
  isProtectedWorkPaused,
  resetIdentityBoundaryForTests,
  transitionIdentity,
} from '@/session/identityBoundary';
import { trackingFlag } from '@/gps/queue';
import { useSessionStore } from '@/stores/sessionStore';

jest.mock('@/api/auth', () => ({
  selectMembership: jest.fn(),
  login: jest.fn(),
  logout: jest.fn(),
  getMe: jest.fn(),
  updatePreferences: jest.fn(),
}));

jest.mock('@/features/documents/privateFile', () => ({
  clearPrivateAttachmentCache: jest.fn(async () => undefined),
}));

const mockPausedDuringSave: boolean[] = [];
jest.mock('@/session/offlineSession', () => ({
  readOfflineSession: jest.fn(async () => null),
  saveOfflineSession: jest.fn(async () => {
    const boundary = jest.requireActual('@/session/identityBoundary') as { isProtectedWorkPaused: () => boolean };
    mockPausedDuringSave.push(boundary.isProtectedWorkPaused());
  }),
}));

const mockCoherentAtStop: boolean[] = [];
jest.mock('@/gps/tracking', () => ({
  stopTracking: jest.fn(async () => {
    const store = jest.requireActual('@/stores/sessionStore') as { useSessionStore: { getState: () => { sessionCoherent: boolean } } };
    mockCoherentAtStop.push(store.useSessionStore.getState().sessionCoherent);
  }),
  stopCollecting: jest.fn(async () => undefined),
}));

jest.mock('@/database/client', () => ({
  appDatabaseExecutor: () => null,
}));

const selectMembershipMock = jest.mocked(selectMembership);

function company(id: number, name: string): Membership {
  return {
    id,
    role: 'owner',
    status: 'active',
    permissions: ['fastag.read', 'fastag.manage'],
    accepted_at: null,
    company: {
      id,
      uuid: `company-${id}`,
      name,
      code: name,
      status: 'active',
      timezone: 'Asia/Kolkata',
      currency: 'INR',
    },
  };
}

const user: AuthUser = {
  id: 7,
  name: 'A1 Owner',
  email: 'a1-owner@example.test',
  mobile: null,
  locale: 'en',
  preferred_theme: 'light',
  status: 'active',
  is_platform_admin: false,
  platform_role: null,
  mfa_enabled: false,
  last_login_at: null,
};

const alpha = company(10, 'A1 Company Alpha');
const beta = company(20, 'A1 Company Beta');

beforeEach(() => {
  resetIdentityBoundaryForTests();
  selectMembershipMock.mockReset();
  useSessionStore.setState({
    booting: false,
    sessionCoherent: true,
    destination: 'home',
    user,
    memberships: [alpha, beta],
    active: alpha,
  });
  transitionIdentity({ userId: user.id, companyId: alpha.company.id });
});

describe('company switch boundary', () => {
  it('keeps the old header until selection succeeds, then publishes header and visible company together', async () => {
    let duringSelect: { paused: boolean; header: string | null; identityCompany: number | null; visibleCompany: number | null; coherent: boolean } | null = null;
    selectMembershipMock.mockImplementation(async () => {
      duringSelect = {
        paused: isProtectedWorkPaused(),
        header: getActiveCompanyId(),
        identityCompany: currentIdentity().companyId,
        visibleCompany: useSessionStore.getState().active?.company.id ?? null,
        coherent: useSessionStore.getState().sessionCoherent,
      };
      let fetched = false;
      const client = createApiClient({
        baseUrl: 'https://example.test',
        getToken: async () => 'token-a',
        getCompanyId: () => getActiveCompanyId(),
        fetchImpl: async () => {
          fetched = true;
          return new Response(JSON.stringify({ data: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } });
        },
      });
      await expect(client.request({ method: 'POST', path: '/trip-expenses', body: { amount: '1.00' } })).rejects.toMatchObject({
        code: 'identity_changed',
      });
      expect(fetched).toBe(false);
      return { data: { membership: beta }, meta: null, requestId: null };
    });

    await useSessionStore.getState().chooseCompany(beta.company.id);

    expect(duringSelect).toEqual({
      paused: true,
      header: '10',
      identityCompany: 10,
      visibleCompany: 10,
      coherent: false,
    });
    expect(getActiveCompanyId()).toBe('20');
    expect(currentIdentity()).toMatchObject({ userId: 7, companyId: 20 });
    expect(useSessionStore.getState().active?.company.id).toBe(20);
    expect(useSessionStore.getState().sessionCoherent).toBe(true);
    expect(isProtectedWorkPaused()).toBe(false);
  });

  // Screens fetch as soon as the new session is visible; a pause held over the cache write left them failed.
  it('does not keep requests paused while the offline copy of the session is written', async () => {
    mockPausedDuringSave.length = 0;
    selectMembershipMock.mockResolvedValue({ data: { membership: beta }, meta: null, requestId: null });
    await useSessionStore.getState().chooseCompany(beta.company.id);
    expect(mockPausedDuringSave).toEqual([false]);
  });

  // Tracking stops sending once the session is incoherent, so it has to be ended before that.
  it('ends location sharing while the previous identity is still known', async () => {
    mockCoherentAtStop.length = 0;
    trackingFlag.active = true;
    selectMembershipMock.mockResolvedValue({ data: { membership: beta }, meta: null, requestId: null });
    await useSessionStore.getState().chooseCompany(beta.company.id);
    trackingFlag.active = false;
    expect(mockCoherentAtStop).toEqual([true]);
  });

  it('leaves the original company in place when membership selection fails', async () => {
    selectMembershipMock.mockRejectedValue(new Error('select failed'));
    await expect(useSessionStore.getState().chooseCompany(beta.company.id)).rejects.toThrow('select failed');
    expect(getActiveCompanyId()).toBe('10');
    expect(currentIdentity().companyId).toBe(10);
    expect(useSessionStore.getState().active?.company.id).toBe(10);
    expect(useSessionStore.getState().sessionCoherent).toBe(true);
    expect(isProtectedWorkPaused()).toBe(false);
  });

  it('serializes overlapping switches so the visible company matches the last selection', async () => {
    let releaseFirst!: () => void;
    const firstGate = new Promise<void>((resolve) => {
      releaseFirst = resolve;
    });
    let calls = 0;
    selectMembershipMock.mockImplementation(async (_api, companyId: number) => {
      calls += 1;
      if (calls === 1) {
        await firstGate;
      }
      const membership = companyId === beta.company.id ? beta : company(30, 'A1 Company Gamma');
      return { data: { membership }, meta: null, requestId: null };
    });

    const first = useSessionStore.getState().chooseCompany(beta.company.id);
    const second = useSessionStore.getState().chooseCompany(30);
    await Promise.resolve();
    expect(calls).toBe(1);
    releaseFirst();
    await first;
    await second;
    expect(calls).toBe(2);
    expect(currentIdentity().companyId).toBe(30);
    expect(getActiveCompanyId()).toBe('30');
    expect(useSessionStore.getState().active?.company.id).toBe(30);
    expect(useSessionStore.getState().sessionCoherent).toBe(true);
  });
});
