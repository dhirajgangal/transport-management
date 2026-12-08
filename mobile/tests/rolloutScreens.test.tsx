/// <reference types="jest" />
/**
 * Owner and staff rollout screens rendered with React Native Testing Library. The network is replaced; the API client,
 * session store and identity boundary are the real ones. This is not a device or emulator test.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import type { ReactElement } from 'react';
import { AppState } from 'react-native';

import { AccountsHome } from '@/features/accounting/AccountsHome';
import { OwnerDashboard } from '@/features/home/OwnerDashboard';
import { driverMaster, vehicleMaster } from '@/features/masters/catalog';
import { MasterDetail } from '@/features/masters/MasterDetail';
import { MasterForm } from '@/features/masters/MasterForm';
import { DieselList } from '@/features/operations/DieselScreens';
import i18n from '@/i18n';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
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
const reads: string[] = [];
let held: (() => void)[] = [];

const vehicle = {
  id: 4, registration_number: 'GJ01AA0001', ownership_type: 'owned', status: 'active', current_odometer: '11234.5',
  opening_odometer: '0.0', vehicle_type_id: 1, vehicle_type: { id: 1, name: 'Truck' }, insurance_expires_on: '2027-01-15',
};
const driverRecord = { id: 5, name: 'Sample Driver', mobile: '9000000000', employment_status: 'on_leave', licence_expires_on: '2027-03-01', user_id: 12 };

function answer(path: string): unknown {
  if (path === '/vehicles/4') return { vehicle };
  if (path === '/drivers/5') return { driver: driverRecord };
  if (path === '/vehicles/4/assignments') return { assignments: [{ id: 1, driver: { name: 'Sample Driver' }, assigned_from: '2026-11-01T00:00:00Z', assigned_to: null }] };
  if (path === '/masters/dropdowns') return { options: { vehicles: [{ id: 4, registration_number: 'GJ01AA0001' }], fuel_pumps: [{ id: 2, name: 'Sample Pump' }], drivers: [] } };
  if (path.startsWith('/diesel-entries?')) return { diesel_entries: [{ id: 9, vehicle_id: 4, fuel_pump_id: 2, litres: '50.000', amount: '4100.00', filled_on: '2026-11-20', payment_mode: 'credit' }] };
  if (path.startsWith('/trips?')) return { trips: [{ id: 3, trip_number: 'QA-T03', status: 'completed' }] };
  return {};
}

async function serve(url: string, init: { method: string; body?: string }) {
  const path = url.replace('http://api.test', '');
  if (init.method !== 'GET') {
    calls.push({ method: init.method, path, body: init.body ? JSON.parse(init.body) : undefined });
    await new Promise<void>((resolve) => held.push(resolve));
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

const owner = ['masters.manage', 'trips.read', 'trips.manage', 'diesel.manage', 'accounting.read', 'accounting.manage'];
const driver = ['trips.read.own', 'diesel.manage.own'];

async function show(element: ReactElement) {
  await render(<QueryClientProvider client={appQueryClient}>{element}</QueryClientProvider>);
}

const press = async (name: string | RegExp) => fireEvent.press(screen.getAllByRole('button', { name }).at(-1)!);
const writes = (path: string) => calls.filter((call) => call.path === path);

beforeEach(async () => {
  // Entry lists read only while the app is in the foreground.
  Object.defineProperty(AppState, 'currentState', { configurable: true, get: () => 'active' });
  calls.length = 0;
  reads.length = 0;
  held = [];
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

describe('vehicle details', () => {
  it('words stored values for people and keeps the two odometer readings apart', async () => {
    signIn('owner', owner);
    await show(<MasterDetail definition={vehicleMaster} id={4} editHref="/(app)/vehicles/4/edit" />);
    await screen.findByText('Owned');
    expect(screen.getAllByText('Truck').length).toBeGreaterThan(0);
    expect(screen.getByText('Opening odometer (km)')).toBeOnTheScreen();
    expect(screen.queryByText('owned')).toBeNull();
    expect(screen.queryByText('active')).toBeNull();
    expect(screen.queryByText('2027-01-15')).toBeNull();
  });

  it('unassigns a driver only after a second, named confirmation, once', async () => {
    signIn('owner', owner);
    await show(<MasterDetail definition={vehicleMaster} id={4} editHref="/(app)/vehicles/4/edit" />);
    await screen.findByText('Owned');
    await press(/Driver and history/);
    // The button appears with the assignment history, which loads after the sheet opens.
    await screen.findByRole('button', { name: 'Unassign driver' });
    await press('Unassign driver');
    expect(writes('/vehicles/4/unassign-driver')).toHaveLength(0);
    expect(screen.getByText('End the current driver assignment?')).toBeOnTheScreen();
    await press('Unassign driver');
    await press('Unassign driver');
    await waitFor(() => expect(writes('/vehicles/4/unassign-driver')).toHaveLength(1));
  });

  it('shows a driver no management, partnership or archive action', async () => {
    signIn('driver', driver);
    await show(<MasterDetail definition={vehicleMaster} id={4} editHref="/(app)/vehicles/4/edit" />);
    await screen.findByText('Owned');
    expect(screen.queryByText('Partnership and capital')).toBeNull();
    expect(screen.queryByText('Archive')).toBeNull();
    expect(screen.queryByText('Edit vehicle')).toBeNull();
    expect(reads).not.toContain('/masters/dropdowns');
  });
});

describe('master form', () => {
  it('offers to clear a stored date and sends it as null', async () => {
    signIn('owner', owner);
    await show(<MasterForm definition={driverMaster} id={5} />);
    await screen.findByLabelText('Name');
    await press('Next');
    await press('Next');
    await fireEvent.press(await screen.findByRole('button', { name: 'Clear the choice: Licence expires' }));
    await press('Save');
    await waitFor(() => expect(writes('/drivers/5')).toHaveLength(1));
    expect(writes('/drivers/5')[0].body).toMatchObject({ licence_expires_on: null });
  });

  it('names the missing field next to the save button and sends nothing', async () => {
    signIn('owner', owner);
    await show(<MasterForm definition={driverMaster} id={null} />);
    await press('Next');
    expect(screen.getByText('Name: This field is required.')).toBeOnTheScreen();
    expect(writes('/drivers')).toHaveLength(0);
  });

  it('sends one request for repeated taps, with the same body as before', async () => {
    signIn('owner', owner);
    await show(<MasterForm definition={driverMaster} id={null} />);
    await fireEvent.changeText(screen.getByLabelText('Name'), 'New Driver');
    await fireEvent.changeText(screen.getByLabelText('Mobile'), '9000000001');
    // Going forward and back keeps what was typed.
    await press('Next');
    await press('Back');
    expect(screen.getByDisplayValue('New Driver')).toBeOnTheScreen();
    await press('Save now, add the rest later');
    await press('Save now, add the rest later');
    await press('Save now, add the rest later');
    await waitFor(() => expect(writes('/drivers')).toHaveLength(1));
    expect(writes('/drivers')[0].body).toEqual({ name: 'New Driver', mobile: '9000000001' });
  });
});

describe('diesel list', () => {
  it('names the vehicle and pump for an owner', async () => {
    signIn('owner', owner);
    await show(<DieselList />);
    expect(await screen.findByText(/Sample Pump/)).toBeOnTheScreen();
    expect(screen.getByText(/GJ01AA0001/)).toBeOnTheScreen();
    expect(screen.queryByText(/· credit/)).toBeNull();
  });

  it('names for a driver only what the server lists for a driver', async () => {
    signIn('driver', driver);
    await show(<DieselList />);
    expect(await screen.findByText(/Sample Pump/)).toBeOnTheScreen();
    // The stub returns a vehicle list; a real driver response has none, and the row then omits it.
    expect(reads).not.toContain('/vehicles?per_page=100');
  });
});

describe('accounts home', () => {
  const links = () => screen.getAllByRole('button').length;

  it('offers a read-only login no entry actions', async () => {
    signIn('office_staff', ['accounting.read']);
    await show(<AccountsHome />);
    await press('Books, loans and more');
    for (const name of [/Account transfer/, /EMI payment/, /FASTag/, /Partner capital/, /Advance settlement/]) {
      expect(screen.queryByRole('button', { name })).toBeNull();
    }
    // Chart, journals, periods, payment accounts, party ledger, receipts, pump ledger, pump payments, two ageing reports, unallocated money and reports.
    expect(links()).toBe(13);
  });

  it('lists each permitted destination once', async () => {
    signIn('owner', ['accounting.read', 'accounting.manage', 'loans.manage', 'cash_credit.manage', 'driver_compensation.manage', 'fastag.manage', 'capital.manage', 'expenses.post', 'trips.commercial.read']);
    await show(<AccountsHome />);
    expect(screen.queryByRole('button', { name: /Journal/ })).toBeNull();
    await press('Books, loans and more');
    expect(links()).toBe(31);
  });
});

describe('staff home', () => {
  it('starts with the completed trips waiting to be verified', async () => {
    signIn('office_staff', ['trips.read', 'trips.manage']);
    await show(<OwnerDashboard />);
    expect(await screen.findByText(/^Trips to verify/)).toBeOnTheScreen();
    await waitFor(() => expect(reads.some((path) => path.startsWith('/trips?') && path.includes('status=completed'))).toBe(true));
  });

  it('does not ask for them without trip management', async () => {
    signIn('office_staff', ['trips.read']);
    await show(<OwnerDashboard />);
    await screen.findByText('QA-T03');
    expect(screen.queryByText(/^Trips to verify/)).toBeNull();
    expect(reads.some((path) => path.includes('status=completed'))).toBe(false);
  });
});
