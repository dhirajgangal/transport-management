/// <reference types="jest" />
/**
 * Receipt and pump payment recovery, and the FASTag wallet choice. Network and secure storage are
 * replaced; the API client, identity boundary and saved-entry logic are real. Not a device test.
 */
import { QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import { EntryForm, type EntryKind } from '@/features/accounting/EntryForm';
import { discardSavedTransfer, loadSavedTransfer, resendSavedTransfer, sendNewSettlement, type PendingTransfer } from '@/features/accounting/pendingTransfer';
import { secureStore } from '@/security/secureStore';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSessionStore } from '@/stores/sessionStore';

const mockValues = new Map<string, string>();
const mockFetch = jest.fn();

jest.mock('@/components/DateField', () => {
  const { TextInput } = jest.requireActual('react-native');
  return { DateField: ({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) => <TextInput accessibilityLabel={label} value={value} onChangeText={onChange} /> };
});
jest.mock('expo-router', () => ({ useRouter: () => ({ back: jest.fn() }), usePreventRemove: () => jest.fn() }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(), set: jest.fn(), remove: jest.fn() } }));
jest.mock('@/api/runtime', () => {
  const { createApiClient } = jest.requireActual<typeof import('@/api/client')>('@/api/client');
  const { getActiveCompanyId } = jest.requireActual<typeof import('@/api/companyContext')>('@/api/companyContext');
  return { api: createApiClient({ baseUrl: 'http://api.test', getToken: async () => 'test-token', getCompanyId: getActiveCompanyId, fetchImpl: (...args: unknown[]) => mockFetch(...args) }) };
});
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

type Sent = { method: string; path: string; body?: Record<string, unknown> };
const sent: Sent[] = [];
const posted = new Map<string, Record<string, unknown>>();
let lose = false;

async function serve(url: string, init: { method: string; body?: string }) {
  const path = url.replace('http://api.test', '');
  const reply = (status: number, body: unknown) => ({ ok: status < 400, status, headers: new Headers(), text: async () => JSON.stringify(body) });
  const ok = (data: unknown, status = 200) => reply(status, { success: true, data });
  if (path === '/masters/dropdowns') return ok({ options: {} });
  if (path === '/accounting/payment-accounts') return ok({ payment_accounts: [{ id: 5, name: 'QA bank' }] });
  if (path === '/accounting/fastag-accounts') return ok({ fastag_accounts: [{ id: 11, name: 'Wallet one' }, { id: 12, name: 'Wallet two' }] });
  const body = init.body ? (JSON.parse(init.body) as Record<string, unknown>) : undefined;
  sent.push({ method: init.method, path, body });
  const [, , resource, uuid, action] = path.split('/');
  const key = resource === 'party-receipts' ? 'party_receipt' : 'pump_payment';
  if (path.includes('fastag-accounts')) {
    const key = String(body!.client_uuid);
    const document = posted.get(key) ?? { ...body, company_id: 2, amount: Number(body!.amount).toFixed(2), transaction_date: String(body!.transaction_date) };
    posted.set(key, document);
    if (lose) throw new TypeError('Network request failed');
    return ok({ fastag_transaction: document }, 201);
  }
  if (action === 'cancel') return ok({ state: 'cancelled', client_uuid: uuid });
  const clientUuid = String(body!.client_uuid);
  const dateField = key === 'party_receipt' ? 'receipt_date' : 'payment_date';
  const document = posted.get(clientUuid) ?? { ...body, company_id: 2, amount: Number(body!.amount).toFixed(2), [dateField]: `${body![dateField]}T00:00:00.000000Z` };
  posted.set(clientUuid, document);
  if (lose) throw new TypeError('Network request failed');
  return ok({ [key]: document }, 201);
}

beforeEach(() => {
  mockValues.clear();
  sent.length = 0;
  posted.clear();
  lose = false;
  mockFetch.mockReset().mockImplementation(serve);
  jest.mocked(secureStore.get).mockImplementation(async (key) => mockValues.get(key) ?? null);
  jest.mocked(secureStore.set).mockImplementation(async (key, value) => { mockValues.set(key, value); });
  jest.mocked(secureStore.remove).mockImplementation(async (key) => { mockValues.delete(key); });
  useConnectivityStore.setState({ online: true });
  const membership = {
    id: 1, role: 'owner', status: 'active', permissions: ['accounting.manage', 'fastag.manage'], accepted_at: null,
    company: { id: 2, uuid: 'c2', name: 'QA', code: 'QA', status: 'active', timezone: 'Asia/Kolkata', currency: 'INR' },
  };
  transitionIdentity({ userId: 7, companyId: 2 });
  useSessionStore.setState({
    booting: false, sessionCoherent: true, destination: 'home', active: membership, memberships: [membership],
    user: {
      id: 7, name: 'QA', email: 'qa@example.test', mobile: null, locale: 'en', preferred_theme: 'light',
      status: 'active', is_platform_admin: false, platform_role: null, mfa_enabled: false, last_login_at: null,
    },
  });
});
afterEach(() => appQueryClient.clear());

const details = (kind: 'receipt' | 'payment') => ({
  kind, partyId: '3', pumpId: '4', paymentAccountId: '5', allocationId: '9', allocationAmount: '10', amount: '31', date: '2026-12-03',
});
const posts = () => sent.filter((call) => call.method === 'POST');
const record = async (kind: 'receipt' | 'payment') => (await loadSavedTransfer(kind) as { record: PendingTransfer }).record;
const show = (kind: EntryKind) => render(<QueryClientProvider client={appQueryClient}><EntryForm kind={kind} /></QueryClientProvider>);

describe.each(['receipt', 'payment'] as const)('%s with an unconfirmed result', (kind) => {
  it('stays saved, blocks a second entry and resends the same bytes under the same key', async () => {
    lose = true;
    await expect(sendNewSettlement(details(kind))).rejects.toMatchObject({ code: 'settlement_unconfirmed' });
    await expect(sendNewSettlement(details(kind))).rejects.toMatchObject({ code: 'settlement_pending' });
    expect(posts()).toHaveLength(1);

    // A restart or sign-out clears memory; the record is in secure storage.
    transitionIdentity({ userId: null, companyId: null });
    transitionIdentity({ userId: 7, companyId: 2 });
    lose = false;
    await expect(resendSavedTransfer(await record(kind))).resolves.toBe('posted');
    expect(posts()).toHaveLength(2);
    expect(posts()[1].body).toEqual(posts()[0].body);
    expect(posted.size).toBe(1);
    expect(mockValues.size).toBe(0);
  });

  it('is removed only when the server confirms the cancellation', async () => {
    lose = true;
    await expect(sendNewSettlement(details(kind))).rejects.toBeTruthy();
    posted.clear();
    await expect(discardSavedTransfer(await record(kind))).resolves.toBe('cancelled');
    expect(mockValues.size).toBe(0);
  });

  it('replaces the form with the saved entry', async () => {
    lose = true;
    await expect(sendNewSettlement(details(kind))).rejects.toBeTruthy();
    await show(kind);
    await screen.findByText('Unconfirmed entry');
    expect(screen.queryByLabelText('Amount')).toBeNull();
  });
});

const choose = async (label: string, option: string) => {
  await fireEvent.press(screen.getByRole('button', { name: new RegExp(`^${label}: `) }));
  await fireEvent.press(screen.getAllByText(option).at(-1)!);
};

async function fillRecharge() {
  await render(<QueryClientProvider client={appQueryClient}><EntryForm kind="recharge" accountId="11" /></QueryClientProvider>);
  await screen.findByRole('button', { name: /^Payment account: / });
  await waitFor(() => expect(appQueryClient.isFetching()).toBe(0));
  await choose('FASTag wallet', 'Wallet two');
  await choose('Payment account', 'QA bank');
  await fireEvent.changeText(screen.getByLabelText('Amount'), '50');
  await fireEvent.changeText(screen.getByLabelText('Entry date'), '2026-12-03');
  await fireEvent.press(screen.getByRole('button', { name: 'Save' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Confirm' }));
}

it('posts a FASTag recharge to the wallet the user selects, not the one the screen was opened from', async () => {
  await fillRecharge();
  await waitFor(() => expect(posts()).toHaveLength(1));
  expect(posts()[0].path).toBe('/accounting/fastag-accounts/12/recharges');
});

it('keeps an unconfirmed recharge across a restart and resends it to the same wallet under the same key', async () => {
  lose = true;
  await fillRecharge();
  await screen.findByText('Unconfirmed entry');

  transitionIdentity({ userId: null, companyId: null });
  transitionIdentity({ userId: 7, companyId: 2 });
  lose = false;
  const saved = (await loadSavedTransfer('recharge') as { record: PendingTransfer }).record;
  await expect(resendSavedTransfer(saved)).resolves.toBe('posted');
  expect(posts()).toHaveLength(2);
  expect(posts()[1]).toEqual(posts()[0]);
  expect(posted.size).toBe(1);
  expect(mockValues.size).toBe(0);
});
