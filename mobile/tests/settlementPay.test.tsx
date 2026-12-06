/// <reference types="jest" />
/** Settlement posting, approvals' totals and driver pay with a replaced network. Not a device test. */
import { QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import '@/i18n';

import { SettlementScreen } from '@/features/accounting/SettlementScreen';
import { DriverPayScreen } from '@/features/drivers/DriverPayScreen';
import { tripRoute } from '@/features/operations/tripPresentation';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockFetch = jest.fn();
const mockValues = new Map<string, string>();

jest.mock('@/security/secureStore', () => ({ secureStore: {
  get: async (key: string) => mockValues.get(key) ?? null,
  set: async (key: string, value: string) => { mockValues.set(key, value); },
  remove: async (key: string) => { mockValues.delete(key); },
} }));

jest.mock('@/components/DateField', () => {
  const { TextInput } = jest.requireActual('react-native');
  return { DateField: ({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) => <TextInput accessibilityLabel={label} value={value} onChangeText={onChange} /> };
});
jest.mock('expo-router', () => ({ useRouter: () => ({ back: jest.fn(), push: jest.fn() }), usePreventRemove: () => jest.fn() }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/api/runtime', () => {
  const { createApiClient } = jest.requireActual<typeof import('@/api/client')>('@/api/client');
  return { api: createApiClient({ baseUrl: 'http://api.test', getToken: async () => 'test-token', getCompanyId: () => '2', fetchImpl: (...args: unknown[]) => mockFetch(...args) }) };
});
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

type Sent = { path: string; body: Record<string, unknown>; key: string | null };
const posts: Sent[] = [];
let settlement: Record<string, unknown> = {};
let lose = false;

async function serve(url: string, init: { method: string; body?: string; headers: Record<string, string> }) {
  const path = url.replace('http://api.test', '');
  const ok = (data: unknown) => ({ ok: true, status: 200, headers: new Headers(), text: async () => JSON.stringify({ success: true, data }) });
  if (init.method === 'POST') {
    posts.push({ path, body: JSON.parse(init.body ?? '{}'), key: new Headers(init.headers).get('Idempotency-Key') });
    if (lose) throw new TypeError('Network request failed');
    return ok({});
  }
  if (path.endsWith('/advance-settlement')) return ok({ advance_settlement: settlement });
  if (path.endsWith('/advances')) return ok({ advances: [{ id: 4, amount: '1000.00', posting_status: 'posted' }] });
  if (path === '/accounting/payment-accounts') return ok({ payment_accounts: [{ id: 5, name: 'QA bank' }] });
  if (path === '/driver/compensation') {
    return ok({ driver_pay: { driver_id: 1, driver_name: 'QA Driver', compensation_type: 'daily_rate_driver', salary_history: [], salary_records: [], salary_advances: [{ id: 3, amount: '100.00', unallocated_amount: '0.00', advance_date: '2026-12-01' }],
      salary_ledger: { lines: [], months: [{ month: '2026-12', opening: '0.00', earned: '15000.00', given: '11700.00', closing: '3300.00' }] },
      compensation_entries: [{ id: 9, trip_number: 'T1', compensation_type: 'daily_rate_driver', days: 3, rate_snapshot: '1400.00', amount: '4200.00', paid_amount: '0.00', posting_status: 'pending' }] } });
  }
  return ok({ options: {} });
}

function signIn(role: string, permissions: string[]) {
  const membership = { id: 1, role, status: 'active', permissions, accepted_at: null, company: { id: 2, uuid: 'c2', name: 'QA', code: 'QA', status: 'active', timezone: 'Asia/Kolkata', currency: 'INR' } };
  transitionIdentity({ userId: 7, companyId: 2 });
  useSessionStore.setState({
    booting: false, sessionCoherent: true, destination: 'home', active: membership, memberships: [membership],
    user: { id: 7, name: 'QA', email: 'qa@example.test', mobile: null, locale: 'en', preferred_theme: 'light', status: 'active', is_platform_admin: false, platform_role: null, mfa_enabled: false, last_login_at: null },
  });
}

beforeEach(() => {
  posts.length = 0;
  mockValues.clear();
  lose = false;
  mockFetch.mockReset().mockImplementation(serve);
  useConnectivityStore.setState({ online: true });
  settlement = { total_advance_amount: '1000.00', total_actual_expense_amount: '1600.00', pending_expense_amount: '0.00', rejected_expense_amount: '50.00', utilized_amount: '1000.00', returned_amount: '0.00', unused_advance_amount: '0.00', reimbursement_payable_amount: '600.00', outstanding_amount: '600.00', posting_status: 'posted', settlement_id: 3 };
});
afterEach(() => appQueryClient.clear());

const show = (node: React.ReactNode) => render(<QueryClientProvider client={appQueryClient}>{node}</QueryClientProvider>);

it('pays a reimbursement once, and resends an unanswered one under the same key', async () => {
  signIn('owner', ['trips.commercial.read', 'accounting.manage']);
  await show(<SettlementScreen initialTripId="8" />);
  await fireEvent.press(await screen.findByRole('button', { name: 'Pay reimbursement' }));
  await waitFor(() => expect(appQueryClient.isFetching()).toBe(0));
  await fireEvent.press(screen.getByRole('button', { name: /^Payment account: / }));
  await fireEvent.press(screen.getAllByText('QA bank').at(-1)!);
  const confirm = async () => {
    await fireEvent.press(screen.getAllByRole('button', { name: 'Pay reimbursement' }).at(-1)!);
    await fireEvent.press(screen.getByRole('button', { name: 'Confirm' }));
  };
  lose = true;
  await confirm();
  await waitFor(() => expect(posts).toHaveLength(1));
  await waitFor(() => expect(appQueryClient.isMutating()).toBe(0));
  lose = false;
  // The entry is saved on the device; only it can be sent again or discarded.
  await screen.findByText('Unconfirmed entry');
  expect(screen.queryByRole('button', { name: 'Pay reimbursement' })).toBeNull();
  await fireEvent.press(screen.getByRole('button', { name: 'Send again' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Confirm' }));
  await waitFor(() => expect(posts).toHaveLength(2));
  await waitFor(() => expect(mockValues.size).toBe(0));
  expect(posts[0].path).toBe('/accounting/driver-advance-settlements/3/reimbursement-payments');
  expect(posts[0].body).toMatchObject({ amount: '600.00', payment_account_id: 5 });
  expect(posts[1]).toEqual(posts[0]);
  expect(posts[0].key).toBeTruthy();
});

it('does not offer posting while expenses are pending', async () => {
  signIn('owner', ['trips.commercial.read', 'accounting.manage', 'trips.manage']);
  settlement = { ...settlement, posting_status: 'pending', pending_expense_amount: '900.00' };
  await show(<SettlementScreen initialTripId="8" />);
  await screen.findByText('Approve or reject the pending expenses before posting the settlement.');
  expect(screen.queryByRole('button', { name: 'Post settlement' })).toBeNull();
});

it('shows a driver their own pay with no money actions', async () => {
  signIn('driver', []);
  await show(<DriverPayScreen />);
  await screen.findByText('₹4,200.00');
  expect(screen.queryByRole('button', { name: 'Pay trip amount' })).toBeNull();
  // Month totals have no id; they must still be listed.
  expect(screen.getByText('2026-12')).toBeTruthy();
});

it('heads a trip by its load places when it has no route of its own', () => {
  expect(tripRoute({ load_places: [{ origin_name_snapshot: 'Amreli', destination_name_snapshot: 'Deesa' }, { origin_name_snapshot: 'Deesa', destination_name_snapshot: 'Surat' }] })).toBe('Amreli → Deesa → Surat');
  expect(tripRoute({ origin_name_snapshot: 'A', destination_name_snapshot: 'B', loads: [{ origin_name_snapshot: 'C' }] })).toBe('A → B');
});
