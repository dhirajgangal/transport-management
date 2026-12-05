/// <reference types="jest" />
/** FASTag import and reconciliation screens with a replaced network. Not a device test. */
import '@/i18n';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';

import { FastagImportScreen, FastagReconciliationScreen } from '@/features/accounting/FastagScreens';
import { transitionIdentity } from '@/session/identityBoundary';

const mockRequest = jest.fn();
let mockPermissions = ['fastag.read', 'fastag.manage', 'fastag.import', 'fastag.reconcile'];

jest.mock('@/api/runtime', () => ({ api: { request: (...args: unknown[]) => mockRequest(...args) } }));
jest.mock('@/session/useTenantScope', () => ({ useTenantScope: () => ({ userId: 7, companyId: 2, permissions: mockPermissions, authenticated: true }) }));
jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn(), back: jest.fn(), replace: jest.fn(), canGoBack: () => true }), usePathname: () => '/' }));
jest.mock('@/components/AppScreen', () => ({ AppScreen: ({ children }: { children: unknown }) => children }));
jest.mock('expo-document-picker', () => ({ getDocumentAsync: jest.fn() }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));

const wrap = (node: React.ReactElement) => render(
  <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { gcTime: Infinity } } })}>{node}</QueryClientProvider>,
);
const posts = () => mockRequest.mock.calls.map(([call]) => call).filter((call) => call.method === 'POST');

beforeEach(() => {
  mockRequest.mockReset();
  mockPermissions = ['fastag.read', 'fastag.manage', 'fastag.import', 'fastag.reconcile'];
  transitionIdentity({ userId: 7, companyId: 2 });
});

const staged = (id: number, extra: Record<string, unknown>) => ({
  id, fastag_account_id: 4, transaction_type: 'toll', amount: '120.00', transaction_at: '2026-11-02T10:00:00Z',
  reconciliation_status: 'unmatched', link: null, ...extra,
});

it('offers no posting on a recharge row and records an unmatched toll once, after confirmation', async () => {
  mockRequest.mockImplementation(async ({ method }: { method?: string }) => (method === 'POST' ? { data: {} } : { data: { staged_transactions: [
    staged(1, { transaction_type: 'recharge', amount: '500.00' }),
    staged(2, { reconciliation_status: 'review_required', link: { id: 9, match_status: 'unmatched', approval_status: 'pending', difference_amount: null } }),
  ] } }));
  await wrap(<FastagReconciliationScreen />);
  expect(await screen.findByText('Not a toll. No expense is recorded.')).toBeTruthy();
  expect(screen.getAllByText('Record as toll expense')).toHaveLength(1);
  await fireEvent.press(screen.getByText('Record as toll expense'));
  expect(posts()).toHaveLength(0);
  await fireEvent.press(screen.getByText('Confirm'));
  await waitFor(() => expect(posts()).toEqual([expect.objectContaining({ path: '/accounting/fastag/reconciliation/9/approve', body: { create_journal: true } })]));
});

it('asks for the difference to be confirmed before a match can be approved', async () => {
  mockRequest.mockResolvedValue({ data: { staged_transactions: [
    staged(3, { reconciliation_status: 'review_required', link: { id: 11, match_status: 'review_required', approval_status: 'pending', manual_amount: '100.00', staged_total: '120.00', difference_amount: '20.00' } }),
  ] } });
  await wrap(<FastagReconciliationScreen />);
  expect(await screen.findByText('Confirm difference')).toBeTruthy();
  expect(screen.queryByText('Approve without a new expense')).toBeNull();
  expect(screen.queryByText('Record as toll expense')).toBeNull();
});

it('checks a statement without saving before it can be imported', async () => {
  const record = { id: 5, status: 'mapped', original_filename: 'synthetic.csv', row_count: 2, staged_count: 0, issue_count: 0,
    preview: { headers: ['When', 'Value'], resolved_indexes: { transaction_at: 0, amount: 1 }, mapped_sample: [{ row: 2, normalized: { transaction_at: '2026-11-02 10:00:00', amount: '120.00', transaction_type: 'toll' } }] } };
  mockRequest.mockImplementation(async ({ method }: { method?: string }) => ({ data: { statement_import: method === 'POST'
    ? { ...record, status: 'validated', row_count: 2, staged_count: 1, issue_count: 1, issues: [{ row: 3, code: 'duplicate_row' }] }
    : record } }));
  await wrap(<FastagImportScreen id="5" />);
  expect(await screen.findByText('Check statement')).toBeTruthy();
  expect(screen.queryByText('Import rows')).toBeNull();
  await fireEvent.press(screen.getByText('Check statement'));
  await fireEvent.press(screen.getByText('Confirm'));
  expect(await screen.findByText('Row 3: Already imported.')).toBeTruthy();
  expect(posts()).toEqual([expect.objectContaining({ path: '/accounting/fastag/statement-imports/5/validate', body: { dry_run: true } })]);
  expect(screen.getByText('Import rows')).toBeTruthy();
});

it('does not load imports for a user without FASTag permission', async () => {
  mockPermissions = [];
  await wrap(<FastagImportScreen id="5" />);
  expect(mockRequest).not.toHaveBeenCalled();
});
