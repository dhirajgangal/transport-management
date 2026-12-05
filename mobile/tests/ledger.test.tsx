/// <reference types="jest" />
/** Receipt detail: allocation and reversal entry points. Replaced network; not a device test. */
import '@/i18n';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, waitFor } from '@testing-library/react-native';

import { DocumentScreen } from '@/features/accounting/OutstandingScreens';
import { transitionIdentity } from '@/session/identityBoundary';

const mockRequest = jest.fn();
let mockPermissions = ['accounting.read', 'ledger.party.manage'];

jest.mock('@/api/runtime', () => ({ api: { request: (...args: unknown[]) => mockRequest(...args) } }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: async () => null, set: async () => undefined, remove: async () => undefined } }));
jest.mock('@/session/useTenantScope', () => ({ useTenantScope: () => ({ userId: 7, companyId: 2, permissions: mockPermissions, authenticated: true }) }));
jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn(), back: jest.fn() }), usePathname: () => '/' }));
jest.mock('@/components/AppScreen', () => ({ AppScreen: ({ children }: { children: unknown }) => children }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));

const wrap = () => render(
  <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity } } })}><DocumentScreen side="receipt" id="3" /></QueryClientProvider>,
);
let status = 'posted';

beforeEach(() => {
  status = 'posted';
  mockPermissions = ['accounting.read', 'ledger.party.manage'];
  mockRequest.mockReset().mockImplementation(async ({ path }: { path: string }) => ({ data: path.endsWith('/receivables')
    ? { receivables: [{ id: 5, outstanding_amount: '600.00' }] }
    : { party_receipt: { id: 3, party_id: 9, status, amount: '600.00', allocated_amount: '400.00', unallocated_amount: '200.00', receipt_date: '2026-11-05' } } }));
  transitionIdentity({ userId: 7, companyId: 2 });
});

it('offers allocation and reversal on a posted receipt with money left', async () => {
  await wrap();
  expect(await screen.findByText('Allocate')).toBeTruthy();
  expect(screen.getByText('Reverse entry')).toBeTruthy();
});

it('offers neither on a reversed receipt', async () => {
  status = 'reversed';
  await wrap();
  expect(await screen.findByText(/both kept/)).toBeTruthy();
  expect(screen.queryByText('Allocate')).toBeNull();
  expect(screen.queryByText('Reverse entry')).toBeNull();
});

it('offers neither to a read-only login', async () => {
  mockPermissions = ['accounting.read'];
  await wrap();
  await waitFor(() => expect(screen.getByText('Not allocated')).toBeTruthy());
  expect(screen.queryByText('Allocate')).toBeNull();
  expect(screen.queryByText('Reverse entry')).toBeNull();
});
