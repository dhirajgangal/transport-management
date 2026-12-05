/// <reference types="jest" />
/** Report table and closing review. Replaced network; not a device test. */
import '@/i18n';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react-native';

import { ClosingScreen, ReportScreen } from '@/features/reports/ReportScreens';
import { transitionIdentity } from '@/session/identityBoundary';

const mockRequest = jest.fn();
let mockPermissions = ['reports.profit.read'];

jest.mock('@/api/runtime', () => ({ api: { request: (...args: unknown[]) => mockRequest(...args) } }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: async () => null, set: async () => undefined, remove: async () => undefined } }));
jest.mock('@/session/useTenantScope', () => ({ useTenantScope: () => ({ userId: 7, companyId: 2, permissions: mockPermissions, authenticated: true }) }));
jest.mock('@/session/usePermissions', () => ({ usePermissions: () => mockPermissions }));
jest.mock('expo-router', () => ({ useRouter: () => ({ push: jest.fn(), back: jest.fn() }), usePathname: () => '/' }));
jest.mock('@/components/AppScreen', () => ({ AppScreen: ({ children }: { children: unknown }) => children }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));

const wrap = (node: React.ReactElement) => render(
  <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity } } })}>{node}</QueryClientProvider>,
);

beforeEach(() => {
  mockPermissions = ['reports.profit.read'];
  mockRequest.mockReset().mockImplementation(async ({ path }: { path: string }) => ({ data: path.startsWith('/reports/')
    ? { report: {
      type: 'profit_loss', to_date: '2026-11-30', from_date: '2026-11-01', total_rows: 1, has_more: false,
      columns: [{ key: 'section', kind: 'code' }, { key: 'account', kind: 'text' }, { key: 'amount', kind: 'money' }],
      rows: [{ section: 'expense', account: 'Diesel', amount: '1200.00' }],
      summary: [{ key: 'contribution', kind: 'money', value: '800.00' }, { key: 'profit', kind: 'money', value: '-1200.00' }],
      chart: [], notes: ['contribution_not_profit'],
    } }
    : { monthly_closings: [] } }));
  transitionIdentity({ userId: 7, companyId: 2 });
});

it('shows contribution and recorded profit separately and marks the report a draft', async () => {
  await wrap(<ReportScreen type="profit_loss" />);
  expect(await screen.findByText('Trip contribution')).toBeTruthy();
  expect(screen.getByText('Recorded profit or loss')).toBeTruthy();
  expect(screen.getByText('Draft, not final')).toBeTruthy();
  expect(screen.getByText('Diesel')).toBeTruthy();
  expect(screen.getByText('Excel')).toBeTruthy();
});

it('asks for nothing without report permission', async () => {
  mockPermissions = [];
  await wrap(<ReportScreen type="profit_loss" />);
  expect(mockRequest).not.toHaveBeenCalled();
});

it('offers no way to finalize a month', async () => {
  mockPermissions = ['accounting.manage'];
  await wrap(<ClosingScreen />);
  expect(await screen.findByText(/review only/)).toBeTruthy();
  expect(screen.queryByText(/finali[sz]e/i)).toBeNull();
});
