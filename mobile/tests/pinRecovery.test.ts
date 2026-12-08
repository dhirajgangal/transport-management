import { pinLogin, selectMembership } from '@/api/auth';
import { saveOfflineSession } from '@/session/offlineSession';
import { useSessionStore } from '@/stores/sessionStore';
import { resources } from '@/i18n/resources';

jest.mock('@/api/auth', () => ({ pinLogin: jest.fn(), logout: jest.fn(), getMe: jest.fn(), selectMembership: jest.fn(), updatePreferences: jest.fn() }));
jest.mock('@/security/secureStore', () => ({ secureStore: { get: jest.fn(async () => null), set: jest.fn(async () => undefined), remove: jest.fn(async () => undefined) } }));
jest.mock('@/features/documents/privateFile', () => ({ clearPrivateAttachmentCache: jest.fn(async () => undefined) }));
jest.mock('@/session/offlineSession', () => ({ readOfflineSession: jest.fn(async () => null), saveOfflineSession: jest.fn(async () => undefined) }));
jest.mock('@/database/client', () => ({ appDatabaseExecutor: () => null }));

const membership = { company: { id: 7, name: 'QA' }, role: 'owner', permissions: [] };

function answer(extra: Record<string, unknown>) {
  jest.mocked(pinLogin).mockResolvedValue({ data: { token: 't', user: { id: 1, locale: 'en' }, memberships: [membership], ...extra } } as never);
  jest.mocked(selectMembership).mockResolvedValue({ data: { membership } } as never);
}

const signIn = () => useSessionStore.getState().signInWithPin({ mobile: '9825000000', pin: '482615', deviceUuid: 'd', platform: 'android' });

it('asks for an own PIN after a temporary one, and keeps that session off the offline store', async () => {
  answer({ pin_temporary: true, pin_setup_required: true });

  await signIn();

  expect(useSessionStore.getState().pinSetupRequired).toBe(true);
  expect(saveOfflineSession).not.toHaveBeenCalledWith(expect.objectContaining({ active: membership }));
});

it('does not push a PIN screen on a session that only has no PIN yet', async () => {
  answer({ pin_setup_required: true });

  await signIn();

  expect(useSessionStore.getState().pinSetupRequired).toBe(false);
});

it('words the sign-in and recovery screens as approved in Gujarati', () => {
  const { gu } = resources;
  expect([gu.pin.mobile, gu.pin.six, gu.auth.submit, gu.pin.forgotLink]).toEqual(['મોબાઇલ નંબર', 'છ અંકનો પિન', 'લોગિન કરો', 'પિન ભૂલી ગયા?']);
  expect([gu.account.registeredEmail, gu.account.sendLink, gu.account.backToLogin, gu.account.staffAsk]).toEqual([
    'રજિસ્ટર્ડ ઈમેલ સરનામું', 'પિન બદલવાની લિંક મોકલો', 'લોગિન પર પાછા જાઓ', 'સ્ટાફ અને ડ્રાઇવર પિન બદલવા માટે માલિકનો સંપર્ક કરે.',
  ]);
  expect([gu.login.setPin, gu.login.changePin, gu.login.newPin, gu.login.confirmPin, gu.login.savePin, gu.login.enable, gu.login.disable]).toEqual([
    'પિન બનાવો', 'પિન બદલો', 'નવો પિન', 'ફરીથી પિન નાખો', 'પિન સાચવો', 'લોગિન ચાલુ કરો', 'લોગિન બંધ કરો',
  ]);
});
