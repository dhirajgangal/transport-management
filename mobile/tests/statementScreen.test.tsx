/// <reference types="jest" />
/** Statement rows as the server sends them: payment lines have no `id`. Not a device test. */
import { QueryClientProvider } from '@tanstack/react-query';
import { render, screen } from '@testing-library/react-native';

import { StatementScreen } from '@/features/accounting/StatementScreen';
import '@/i18n';
import { appQueryClient, transitionIdentity } from '@/session/identityBoundary';
import { useSessionStore } from '@/stores/sessionStore';

jest.mock('expo-router', () => ({ useRouter: () => ({ back: jest.fn(), push: jest.fn() }) }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@/config/env', () => ({ apiBaseUrl: 'http://api.test' }));
jest.mock('@/api/runtime', () => ({
  api: {
    request: async () => ({
      data: {
        statement: {
          name: 'QA bank', total_debit: '100.00', total_credit: '40.00', closing_balance: '60.00',
          lines: [
            { date: '2026-12-01', journal_entry_id: 1, journal_number: 'J-1', source_type: 'party_receipt', debit: '100.00', credit: '0.00' },
            { date: '2026-12-02', journal_entry_id: 2, journal_number: 'J-2', source_type: 'pump_payment', debit: '0.00', credit: '40.00' },
          ],
        },
      },
      meta: null,
    }),
  },
}));

afterEach(() => appQueryClient.clear());

it('shows every payment statement row with its direction', async () => {
  const membership = {
    id: 1, role: 'owner', status: 'active', permissions: ['accounting.read'], accepted_at: null,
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
  await render(<QueryClientProvider client={appQueryClient}><StatementScreen kind="payment" id={1} /></QueryClientProvider>);
  expect(await screen.findByText('Party receipt')).toBeOnTheScreen();
  expect(screen.getByText('Pump payment')).toBeOnTheScreen();
  expect(screen.getByText('+₹100.00')).toBeOnTheScreen();
  expect(screen.getByText('−₹40.00')).toBeOnTheScreen();
});
