import { pinLogin, selectMembership, updatePreferences } from '@/api/auth';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSessionStore } from '@/stores/sessionStore';

jest.mock('@/api/auth', () => ({ pinLogin: jest.fn(), logout: jest.fn(), getMe: jest.fn(), selectMembership: jest.fn(), updatePreferences: jest.fn() }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(async () => null), set: jest.fn(async () => undefined), remove: jest.fn(async () => undefined) } }));
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/session/offlineSession', () => ({ readOfflineSession: jest.fn(async () => null), saveOfflineSession: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

it('shows the phone language at sign-in without changing the account', async () => {
  usePreferenceStore.setState({ deviceLocale: 'hi' });
  jest.mocked(pinLogin).mockResolvedValue({ data: { token: 't', user: { id: 1, locale: 'en' }, memberships: [] } } as never);

  await useSessionStore.getState().signInWithPin({ mobile: '9825000000', pin: '482615', deviceUuid: 'd', platform: 'android' });

  expect(useSessionStore.getState().user?.locale).toBe('hi');
  expect(updatePreferences).not.toHaveBeenCalled();
  expect(selectMembership).not.toHaveBeenCalled();
});
