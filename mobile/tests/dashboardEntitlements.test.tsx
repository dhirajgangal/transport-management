/// <reference types="jest" />
/**
 * UAT-018: the home and Accounts screens follow the company's own feature list. The network is
 * replaced; the API client, session store and query client are the real ones.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import type { ReactElement } from 'react';

import { AccountsHome } from '@/features/accounting/AccountsHome';
import { OwnerDashboard } from '@/features/home/OwnerDashboard';
import { featuresForScreen } from '@/features/subscription/features';
import i18n from '@/i18n';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockRouter = { back: jest.fn(), push: jest.fn(), replace: jest.fn(), canGoBack: () => true };
const mockFetch = jest.fn();

jest.mock('expo-router', () => ({
  useRouter: () => mockRouter,
  useFocusEffect: () => undefined,
  usePreventRemove: () => () => undefined,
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


/// What the plan includes decides what is asked for and shown.
let codes: string[] = [];
let failing: Record<string, { status: number; code: string }> = {};
const asked: string[] = [];

function answer(path: string): unknown {
  if (path === '/subscription/entitlements') return { entitlements: { mode: 'enforced', allows_operational_access: true, feature_codes: codes } };
  if (path.startsWith('/accounting/reports/receivables')) return { receivables_report: { total_outstanding: '4321.00' } };
  if (path.startsWith('/accounting/reports/payables')) return { payables_report: { total_outstanding: '765.00' } };
  if (path.startsWith('/accounting/reports/unallocated')) return { unallocated: { party_receipts: [], pump_payments: [] } };
  if (path.startsWith('/trips?')) return { trips: [] };
  if (path === '/dashboard/operations') return { operations: { trips_by_status: { in_progress: 2 } } };
  return {};
}

async function serve(url: string) {
  const path = url.replace('http://api.test', '');
  asked.push(path);
  const refusal = Object.entries(failing).find(([prefix]) => path.startsWith(prefix))?.[1];
  const body = refusal
    ? JSON.stringify({ success: false, error: { code: refusal.code, message: 'refused' } })
    : JSON.stringify({ success: true, data: answer(path) });
  return { ok: !refusal, status: refusal?.status ?? 200, headers: new Headers(), text: async () => body };
}

const ownerPermissions = ['trips.read', 'trips.manage', 'masters.read', 'ledger.party.manage', 'accounting.read'];
const reportsAsked = () => asked.filter((path) => path.startsWith('/accounting/reports') || path.startsWith('/reports'));
const show = async (element: ReactElement) => render(<QueryClientProvider client={appQueryClient}>{element}</QueryClientProvider>);
/** The plan is read first, then what it opens: both rounds have to finish. */
const settled = async () => {
  await waitFor(() => expect(asked).toContain('/dashboard/operations'));
  await waitFor(() => expect(asked).toContain('/subscription/entitlements'));
  await act(async () => { await new Promise((resolve) => setTimeout(resolve, 50)); });
  await waitFor(() => expect(appQueryClient.isFetching()).toBe(0));
};
const dashboard = async (included: string[]) => {
  codes = included;
  signIn('owner', ownerPermissions);
  await show(<OwnerDashboard />);
  await settled();
};

beforeEach(async () => {
  asked.length = 0;
  failing = {};
  mockRouter.push.mockReset();
  mockFetch.mockReset().mockImplementation(serve);
  useConnectivityStore.setState({ online: true });
  await i18n.changeLanguage('en');
});

afterEach(async () => {
  await act(async () => { transitionIdentity({ userId: null, companyId: null }); });
  appQueryClient.clear();
});

it('asks for no money report the plan leaves out, and shows neither a failure nor a zero', async () => {
  await dashboard(['trips.manage']);
  expect(reportsAsked()).toEqual([]);
  expect(screen.queryByText('Something went wrong')).toBeNull();
  expect(screen.getAllByText('Not in your plan').length).toBe(2);
  expect(screen.queryByText(/₹/)).toBeNull();
  expect(screen.getByText('Running trips')).toBeOnTheScreen();
  fireEvent.press(screen.getByRole('button', { name: /Outstanding collection/ }));
  expect(mockRouter.push).toHaveBeenCalledWith('/subscription');
});

it('shows each figure its own feature opens', async () => {
  await dashboard(['ledger.party']);
  expect(screen.getByText('₹4,321.00')).toBeOnTheScreen();
  expect(screen.queryByText('₹765.00')).toBeNull();
  expect(asked.some((path) => path.startsWith('/accounting/reports/payables'))).toBe(false);
  expect(screen.getAllByText('Not in your plan').length).toBe(1);
});

it('shows both figures when reports are included, and drops them when the plan loses them', async () => {
  await dashboard(['reports']);
  expect(screen.getByText('₹4,321.00')).toBeOnTheScreen();
  expect(screen.getByText('₹765.00')).toBeOnTheScreen();
  codes = ['trips.manage'];
  await act(async () => { await appQueryClient.invalidateQueries({ predicate: (query) => query.queryKey.includes('entitlements') }); });
  await waitFor(() => expect(screen.queryByText('₹4,321.00')).toBeNull());
  expect(screen.queryByText('₹765.00')).toBeNull();
});

it('reads a refusal the app did not expect as locked, not as a failure', async () => {
  failing = { '/accounting/reports/receivables': { status: 403, code: 'subscription_feature_denied' } };
  await dashboard(['reports']);
  expect(screen.queryByText('Something went wrong')).toBeNull();
  expect(screen.getByText('Not in your plan')).toBeOnTheScreen();
});

it('still reports a real server error', async () => {
  failing = { '/accounting/reports/payables': { status: 500, code: 'server_error' } };
  await dashboard(['reports']);
  expect(screen.getByText('Something went wrong')).toBeOnTheScreen();
  expect(screen.queryByText('Not in your plan')).toBeNull();
});

it('gives office staff no money cards and asks for no report the plan leaves out', async () => {
  codes = ['trips.manage'];
  signIn('office_staff', ownerPermissions);
  await show(<OwnerDashboard />);
  await settled();
  expect(screen.queryByText('Outstanding collection')).toBeNull();
  expect(reportsAsked()).toEqual([]);
});

it('locks the Accounts figures the same way, without showing 0 / 0', async () => {
  codes = ['trips.manage'];
  signIn('owner', ownerPermissions);
  await show(<AccountsHome />);
  await waitFor(() => expect(screen.getAllByText('Not in your plan').length).toBe(3));
  expect(screen.queryByText('0 / 0')).toBeNull();
  expect(reportsAsked()).toEqual([]);
});

it('covers the report screens a plan does not include', () => {
  expect(featuresForScreen('/accounts/outstanding?side=payable')).toEqual([['reports', 'ledger.pump']]);
  expect(featuresForScreen('/accounts/outstanding')).toEqual([['reports', 'ledger.party']]);
  expect(featuresForScreen('/accounts/unallocated')).toEqual([['reports', 'ledger.party', 'ledger.pump']]);
});
