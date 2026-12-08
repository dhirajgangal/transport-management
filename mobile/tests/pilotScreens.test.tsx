/// <reference types="jest" />
/**
 * Pilot screens rendered with React Native Testing Library. The network is replaced; the API client,
 * session store and identity boundary are the real ones. This is not a device or emulator test.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import type { ReactElement } from 'react';

import { OwnerDashboard } from '@/features/home/OwnerDashboard';
import { TripDetail } from '@/features/operations/TripDetail';
import { TripForm } from '@/features/operations/TripForm';
import i18n from '@/i18n';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockRouter = { back: jest.fn(), push: jest.fn(), replace: jest.fn(), canGoBack: () => true };
const mockGuard: { armed: boolean } = { armed: false };
const mockFetch = jest.fn();

jest.mock('expo-router', () => ({
  useRouter: () => mockRouter,
  useFocusEffect: () => undefined,
  usePreventRemove: (armed: boolean) => {
    mockGuard.armed = armed;
    return () => undefined;
  },
}));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('expo-blur', () => {
  const { View } = jest.requireActual<typeof import('react-native')>('react-native');
  return { BlurView: View, BlurTargetView: View };
});
jest.mock('@react-native-community/datetimepicker', () => ({ __esModule: true, default: () => null, DateTimePickerAndroid: { open: jest.fn() } }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));
jest.mock('@/api/runtime', () => {
  const { createApiClient } = jest.requireActual<typeof import('@/api/client')>('@/api/client');
  const { getActiveCompanyId } = jest.requireActual<typeof import('@/api/companyContext')>('@/api/companyContext');
  return {
    api: createApiClient({
      baseUrl: 'http://api.test',
      getToken: async () => 'test-token',
      getCompanyId: getActiveCompanyId,
      fetchImpl: (...args: unknown[]) => mockFetch(...args),
    }),
  };
});
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

const calls: { method: string; path: string; body: unknown }[] = [];
let held: (() => void)[] = [];
let holdWrites = false;

const trip = {
  id: 3, trip_number: 'QA-T03', status: 'in_progress', vehicle_registration_snapshot: 'GJ01AA0001',
  driver_name_snapshot: 'Sample Driver', driver_id: 1, party_name_snapshot: 'Sample Party', freight_amount: '2500.00',
  origin_name_snapshot: 'Ahmedabad', destination_name_snapshot: 'Rajkot',
};

function answer(path: string): unknown {
  if (path.startsWith('/trips/3/status-history')) return { status_history: [] };
  if (path.startsWith('/trips/3/advances')) return { advances: [] };
  if (path.startsWith('/trips/3/advance-settlement')) return { advance_settlement: null };
  if (path.startsWith('/trips/3/round-trip-report')) return { round_trip_report: null };
  if (path === '/trips/3') return { trip, loads: [{ id: 1, sequence: 1, origin_name_snapshot: 'Ahmedabad', destination_name_snapshot: 'Rajkot', freight_amount: '1500.00' }] };
  if (path === '/masters/dropdowns') return { options: {} };
  if (path.startsWith('/trips?')) return { trips: [] };
  if (path.startsWith('/accounting/reports/receivables')) return { receivables_report: null };
  return {};
}

async function serve(url: string, init: { method: string; body?: string }) {
  const path = url.replace('http://api.test', '');
  if (init.method !== 'GET') {
    calls.push({ method: init.method, path, body: init.body ? JSON.parse(init.body) : undefined });
    if (holdWrites) {
      await new Promise<void>((resolve) => held.push(resolve));
    }
  }
  const body = JSON.stringify({ success: true, data: answer(path) });
  return { ok: true, status: 200, headers: new Headers(), text: async () => body };
}

function signIn(role: string, permissions: string[]) {
  const membership = {
    id: 1, role, status: 'active', permissions, accepted_at: null,
    company: { id: 2, uuid: 'company-2', name: 'QA Company', code: 'QA', status: 'active', timezone: 'Asia/Kolkata', currency: 'INR' },
  };
  transitionIdentity({ userId: 7, companyId: 2 });
  useSessionStore.setState({
    booting: false, sessionCoherent: true, destination: 'home', active: membership, memberships: [membership],
    user: {
      id: 7, name: 'QA User', email: 'qa@example.test', mobile: null, locale: 'en', preferred_theme: 'light',
      status: 'active', is_platform_admin: false, platform_role: null, mfa_enabled: false, last_login_at: null,
    },
  });
}

const owner = ['trips.read', 'trips.manage', 'trips.commercial.read', 'diesel.manage', 'expenses.manage', 'ledger.party.manage', 'accounting.read'];
const driver = ['trips.read.own', 'diesel.manage.own', 'expenses.manage.own'];

async function show(element: ReactElement) {
  await render(<QueryClientProvider client={appQueryClient}>{element}</QueryClientProvider>);
}

const press = async (name: string | RegExp) => fireEvent.press(screen.getAllByRole('button', { name }).at(-1)!);
const writes = (path: string) => calls.filter((call) => call.path === path);

beforeEach(async () => {
  calls.length = 0;
  held = [];
  holdWrites = false;
  mockRouter.back.mockReset();
  mockRouter.push.mockReset();
  mockFetch.mockReset().mockImplementation(serve);
  useConnectivityStore.setState({ online: true });
  await i18n.changeLanguage('en');
});

afterEach(async () => {
  await act(async () => { held.forEach((release) => release()); });
  await act(async () => { transitionIdentity({ userId: null, companyId: null }); });
  appQueryClient.clear();
});

/** The new-trip form is filled in steps; this walks forward to the wanted one. */
async function toStep(step: number) {
  for (let index = 1; index < step; index += 1) await press('Next');
}

describe('create trip', () => {
  it('asks before saving an empty draft and sends nothing until confirmed', async () => {
    signIn('owner', owner);
    await show(<TripForm id={null} />);
    await toStep(4);
    await press('Save');
    expect(screen.getByText('Save an empty draft?')).toBeOnTheScreen();
    expect(writes('/trips')).toHaveLength(0);
    await press('Keep editing');
    expect(writes('/trips')).toHaveLength(0);
    await press('Save');
    await press('Save draft');
    await waitFor(() => expect(writes('/trips')).toHaveLength(1));
    // Only the idempotency key: the same body the form sent before the redesign.
    expect(writes('/trips')[0].body).toEqual({ client_uuid: expect.any(String) });
  });

  it('sends one request for repeated taps and keeps the typed values in the same body', async () => {
    signIn('owner', owner);
    holdWrites = true;
    await show(<TripForm id={null} />);
    await toStep(3);
    await fireEvent.changeText(screen.getByLabelText('Freight'), '1200');
    expect(mockGuard.armed).toBe(true);
    await press('Next');
    await press('Save');
    await press('Save');
    await press('Save');
    await waitFor(() => expect(writes('/trips')).toHaveLength(1));
    expect(writes('/trips')[0].body).toEqual({ client_uuid: expect.any(String), freight_amount: '1200' });
  });

  it('drops the unsaved-changes guard as soon as the identity changes', async () => {
    signIn('owner', owner);
    await show(<TripForm id={null} />);
    await toStep(3);
    await fireEvent.changeText(screen.getByLabelText('Freight'), '1200');
    expect(mockGuard.armed).toBe(true);
    await act(async () => { transitionIdentity({ userId: 7, companyId: 9 }); });
    expect(mockGuard.armed).toBe(false);
  });

  it('does not guard an untouched form', async () => {
    signIn('owner', owner);
    await show(<TripForm id={null} />);
    expect(mockGuard.armed).toBe(false);
  });
});

describe('trip details', () => {
  it('cancels a trip only from the confirmation sheet, once', async () => {
    signIn('owner', owner);
    holdWrites = true;
    await show(<TripDetail id={3} />);
    await screen.findByText('Overview');
    await press('Cancel trip');
    expect(writes('/trips/3/cancel')).toHaveLength(0);
    expect(screen.getByText('A cancelled trip cannot be edited.')).toBeOnTheScreen();
    await press('Cancel trip');
    await press('Cancel trip');
    await waitFor(() => expect(writes('/trips/3/cancel')).toHaveLength(1));
  });

  it('shows a driver no freight, party or driver name, and no cancel or verify', async () => {
    signIn('driver', driver);
    await show(<TripDetail id={3} />);
    await screen.findByText('Overview');
    expect(screen.queryByText(/2,500/)).toBeNull();
    expect(screen.queryByText(/1,500/)).toBeNull();
    expect(screen.queryByText('Sample Party')).toBeNull();
    expect(screen.queryByText('Sample Driver')).toBeNull();
    expect(screen.queryByText('Cancel trip')).toBeNull();
    expect(screen.queryByText('Record advance')).toBeNull();
    expect(screen.queryByText('Edit trip')).toBeNull();
    expect(screen.queryByText('Advance & settlement')).toBeNull();
  });
});

describe('dashboard', () => {
  it('gives a driver only their own entry actions and no money', async () => {
    signIn('driver', driver);
    await show(<OwnerDashboard />);
    expect(screen.getAllByRole('button', { name: 'Diesel' }).length).toBeGreaterThan(0);
    expect(screen.queryByText('Outstanding collection')).toBeNull();
    expect(screen.queryByText('Recognised monthly income')).toBeNull();
    expect(screen.queryByRole('button', { name: 'Receipt' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'New trip' })).toBeNull();
    expect(mockFetch.mock.calls.some(([url]) => String(url).includes('/accounting/'))).toBe(false);
  });

  it('offers the owner the four entry actions and says income is unavailable', async () => {
    signIn('owner', owner);
    await show(<OwnerDashboard />);
    for (const name of ['New trip', 'Diesel', 'Expense', 'Receipt']) {
      expect(screen.getAllByRole('button', { name }).length).toBeGreaterThan(0);
    }
    expect(screen.getByText('Outstanding collection')).toBeOnTheScreen();
    // Charts and secondary figures wait behind one button.
    expect(screen.queryByText('Recognised monthly income')).toBeNull();
    await press('Charts and more figures');
    expect(screen.getByText('Recognised monthly income')).toBeOnTheScreen();
  });
});
