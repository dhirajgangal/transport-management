/// <reference types="jest" />
/**
 * Driver rollout screens rendered with React Native Testing Library. The network is replaced; the API client,
 * session store and identity boundary are the real ones. This is not a device or emulator test.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import type { ReactElement } from 'react';

import { DriverHome } from '@/features/home/DriverHome';
import { DieselForm } from '@/features/operations/DieselScreens';
import { ExpenseForm } from '@/features/operations/ExpenseScreens';
import { TripDetail } from '@/features/operations/TripDetail';
import i18n from '@/i18n';
import { appQueryClient, tenantKey, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockRouter = { back: jest.fn(), push: jest.fn(), replace: jest.fn(), canGoBack: () => true };
const mockGuard: { armed: boolean } = { armed: false };
const mockFetch = jest.fn();

jest.mock('expo-router', () => ({
  useRouter: () => mockRouter,
  useFocusEffect: (effect: () => void | (() => void)) => {
    const { useEffect } = jest.requireActual<typeof import('react')>('react');
    useEffect(effect, [effect]);
  },
  usePreventRemove: (armed: boolean) => {
    mockGuard.armed = armed;
    return () => undefined;
  },
}));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('expo-image', () => ({ Image: jest.requireActual<typeof import('react-native')>('react-native').View }));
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
const mockPick = jest.fn();
jest.mock('@/features/documents/privateFile', () => ({
  clearPrivateAttachmentCache: jest.fn(async () => undefined),
  pickPrivateDocument: () => mockPick(),
  documentForm: () => new FormData(),
}));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

const calls: { method: string; path: string; body: unknown }[] = [];
const reads: string[] = [];
let running: Record<string, unknown>[] = [];
let assigned: Record<string, unknown>[] = [];
let vehicles: Record<string, unknown>[] = [];

const onRoad = { id: 3, trip_number: 'QA-T03', status: 'in_progress', origin_name_snapshot: 'Ahmedabad', destination_name_snapshot: 'Rajkot', vehicle_registration_snapshot: 'GJ01AA0001', freight_amount: '2500.00', driver_name_snapshot: 'Sample Driver' };
const next = { id: 4, trip_number: 'QA-T04', status: 'assigned' };

function answer(path: string): unknown {
  if (path.startsWith('/trips?') && path.includes('status=in_progress')) return { trips: running };
  if (path.startsWith('/trips?') && path.includes('status=assigned')) return { trips: assigned };
  if (path.startsWith('/trips?')) return { trips: [] };
  if (path === '/trips/3') return { trip: onRoad, loads: [] };
  if (path.startsWith('/trips/3/status-history')) return { status_history: [] };
  if (path.startsWith('/vehicles?')) return { vehicles };
  if (path === '/masters/dropdowns') {
    return { options: { fuel_pumps: [{ id: 2, name: 'Sample Pump' }], expense_categories: [{ id: 11, name: 'Greasing expense', code: 'greasing' }, { id: 12, name: 'Toll', code: 'toll' }] } };
  }
  return {};
}

async function serve(url: string, init: { method: string; body?: string }) {
  const path = url.replace('http://api.test', '');
  if (init.method !== 'GET') {
    calls.push({ method: init.method, path, body: typeof init.body === 'string' ? JSON.parse(init.body) : undefined });
  } else {
    reads.push(path);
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

const driver = ['trips.read.own', 'diesel.manage.own', 'expenses.manage.own'];

async function show(element: ReactElement) {
  await render(<QueryClientProvider client={appQueryClient}>{element}</QueryClientProvider>);
}

const press = async (name: string | RegExp) => fireEvent.press(screen.getAllByRole('button', { name }).at(-1)!);

beforeEach(async () => {
  calls.length = 0;
  reads.length = 0;
  running = [onRoad];
  assigned = [next];
  vehicles = [{ id: 4, registration_number: 'GJ01AA0001' }];
  mockPick.mockReset();
  mockRouter.push.mockReset();
  mockFetch.mockReset().mockImplementation(serve);
  useConnectivityStore.setState({ online: true });
  await i18n.changeLanguage('en');
  signIn('driver', driver);
});

afterEach(async () => {
  await act(async () => { transitionIdentity({ userId: null, companyId: null }); });
  appQueryClient.clear();
});

describe('driver home', () => {
  it('leads with the trip on the road and shows no money', async () => {
    await show(<DriverHome />);
    expect(await screen.findByText('My current trip')).toBeOnTheScreen();
    expect(screen.queryByText(/2,500/)).toBeNull();
    expect(screen.queryByText('Sample Driver')).toBeNull();
    expect(reads.some((path) => path.includes('status=assigned'))).toBe(false);
    expect(reads.some((path) => path.startsWith('/accounting') || path.startsWith('/dashboard'))).toBe(false);
    await press('Open trip');
    expect(mockRouter.push).toHaveBeenLastCalledWith('/(app)/trips/3');
  });

  it('fills the expense trip only when exactly one trip is on the road', async () => {
    await show(<DriverHome />);
    await screen.findByText('My current trip');
    await press('Expense');
    expect(mockRouter.push).toHaveBeenLastCalledWith('/(app)/expenses/new?trip=3');
    // The first "Diesel" is the entry shortcut; the second is the module link.
    await fireEvent.press(screen.getAllByRole('button', { name: 'Diesel' })[0]);
    expect(mockRouter.push).toHaveBeenLastCalledWith('/(app)/diesel/new');
  });

  it('does not guess between two running trips', async () => {
    running = [onRoad, { ...onRoad, id: 8, trip_number: 'QA-T08' }];
    await show(<DriverHome />);
    await screen.findByText('Trips in progress: 2');
    await press('Expense');
    expect(mockRouter.push).toHaveBeenLastCalledWith('/(app)/expenses/new');
  });

  it('shows the next assigned trip when none is running, then says when there is none', async () => {
    running = [];
    await show(<DriverHome />);
    expect(await screen.findByText('My next trip')).toBeOnTheScreen();
    await press('Expense');
    expect(mockRouter.push).toHaveBeenLastCalledWith('/(app)/expenses/new');
  });

  it('refreshes when a trip changes elsewhere in the app', async () => {
    await show(<DriverHome />);
    await screen.findByText('My current trip');
    running = [];
    // The same key trip details and the trip form invalidate after a server change.
    await act(async () => { await appQueryClient.invalidateQueries({ queryKey: tenantKey({ userId: 7, companyId: 2 }, 'trips') }); });
    expect(await screen.findByText('My next trip')).toBeOnTheScreen();
  });

  it('says so when no trip is waiting', async () => {
    running = [];
    assigned = [];
    await show(<DriverHome />);
    expect(await screen.findByText('No trip for you yet')).toBeOnTheScreen();
  });
});

describe('driver trip', () => {
  it('leaves out advance and profit sections', async () => {
    await show(<TripDetail id={3} />);
    await screen.findByText('Loads');
    expect(screen.queryByText('Advances')).toBeNull();
    expect(screen.queryByText('Round-trip report')).toBeNull();
    expect(screen.queryByText(/not shown for this login/)).toBeNull();
    expect(reads.some((path) => path.includes('advance') || path.includes('report'))).toBe(false);
  });
});

describe('driver entries', () => {
  it('uploads a receipt once and resends the same expense under the same key when the answer is lost', async () => {
    let created = 0;
    const keys: (string | null)[] = [];
    const bodies: (string | undefined)[] = [];
    mockFetch.mockImplementation(async (url: string, init: { method: string; body?: string }) => {
      const path = url.replace('http://api.test', '');
      if (path === '/driver/trip-expenses' && init.method === 'POST') {
        created += 1;
        keys.push(new Headers((init as { headers?: Record<string, string> }).headers).get('Idempotency-Key'));
        bodies.push(init.body);
        throw new TypeError('Network request failed');
      }
      if (path === '/attachments') {
        const body = JSON.stringify({ success: true, data: { attachment: { id: 70 + calls.length } } });
        calls.push({ method: init.method, path, body: undefined });
        return { ok: true, status: 201, headers: new Headers(), text: async () => body };
      }
      return serve(url, init);
    });
    mockPick.mockResolvedValue({ uri: 'file:///bill.jpg', name: 'bill.jpg', mimeType: 'image/jpeg' });
    await show(<ExpenseForm tripId="3" />);
    await screen.findByRole('button', { name: 'Greasing expense' });
    await press('Greasing expense');
    await fireEvent.changeText(screen.getByLabelText('Amount'), '350');
    await press(/Entry date/);
    await press('Done');
    await press('Photograph or bill');
    await screen.findByText('File selected: bill.jpg');
    await press('Save');
    await screen.findByText('Network request failed.');
    await press('Save');
    // The retry reuses the stored attachment, so it is the same request and the server can replay it.
    await waitFor(() => expect(created).toBe(2));
    expect(calls.filter((call) => call.path === '/attachments')).toHaveLength(1);
    expect(keys[1]).toBe(keys[0]);
    expect(bodies[1]).toBe(bodies[0]);
  });


  it('chooses the only assigned vehicle without treating the form as typed in', async () => {
    await show(<DieselForm tripId="" />);
    expect(await screen.findByLabelText('Vehicle: GJ01AA0001')).toBeOnTheScreen();
    expect(mockGuard.armed).toBe(false);
    await fireEvent.changeText(screen.getByLabelText('Litres'), '10');
    await fireEvent.changeText(screen.getByLabelText('Odometer'), '500');
    await press(/Fuel pump/);
    await press('Sample Pump');
    await press('Save');
    await waitFor(() => expect(calls).toHaveLength(1));
    expect(calls[0].path).toBe('/driver/diesel-entries');
    expect(calls[0].body).toMatchObject({ vehicle_id: '4', fuel_pump_id: '2', litres: '10', odometer_reading: '500' });
    expect(calls[0].body).not.toHaveProperty('trip_id');
  });

  it('chooses no vehicle when there are two', async () => {
    vehicles = [...vehicles, { id: 5, registration_number: 'GJ01AA0002' }];
    await show(<DieselForm tripId="" />);
    await waitFor(() => expect(reads.some((path) => path.startsWith('/vehicles?'))).toBe(true));
    expect(screen.getByLabelText('Vehicle: Choose')).toBeOnTheScreen();
  });

  it('picks a common category in one tap and sends it as before', async () => {
    await show(<ExpenseForm tripId="3" />);
    await screen.findByRole('button', { name: 'Greasing expense' });
    expect(screen.getByText(/Filled in for you/)).toBeOnTheScreen();
    await press('Greasing expense');
    expect(screen.getByLabelText('Category: Greasing expense')).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText('Amount'), '350');
    await press(/Entry date/);
    await press('Done');
    await press('Save');
    await waitFor(() => expect(calls).toHaveLength(1));
    expect(calls[0].path).toBe('/driver/trip-expenses');
    expect(calls[0].body).toMatchObject({ trip_id: '3', expense_category_id: '11', amount: '350', expense_date: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/) });
  });

  it('previews a chosen receipt, keeps it if the picker is closed, and removes it', async () => {
    mockPick.mockResolvedValueOnce({ uri: 'file:///bill.jpg', name: 'bill.jpg', mimeType: 'image/jpeg' }).mockResolvedValueOnce(null);
    await show(<ExpenseForm tripId="3" />);
    await press('Photograph or bill');
    expect(await screen.findByText('File selected: bill.jpg')).toBeOnTheScreen();
    expect(mockGuard.armed).toBe(true);
    await press('Choose another file');
    expect(screen.getByText('File selected: bill.jpg')).toBeOnTheScreen();
    await press('Remove file');
    expect(screen.queryByText('File selected: bill.jpg')).toBeNull();
    expect(calls).toHaveLength(0);
  });
});
