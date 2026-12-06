import { createMemoryStore, ROLE_KEY } from '@/security/memoryStore';
import { signedOutStart, usePreferenceStore } from '@/stores/preferenceStore';

const restart = async (store: ReturnType<typeof createMemoryStore>) => {
  usePreferenceStore.setState({ languageChosen: false, role: null, hydrated: false });
  await usePreferenceStore.getState().hydrate(store, 'en');
  return signedOutStart(usePreferenceStore.getState());
};

describe('first-run onboarding', () => {
  it('resumes at the first unfinished step and stays finished', async () => {
    const store = createMemoryStore();
    expect(await restart(store)).toBe('/language');
    await usePreferenceStore.getState().setLocale(store, 'gu');
    expect(await restart(store)).toBe('/role');
    await usePreferenceStore.getState().setRole(store, 'driver');
    expect(await restart(store)).toBe('/login');
    expect(usePreferenceStore.getState()).toMatchObject({ locale: 'gu', role: 'driver' });
  });

  it('ignores a stored role it does not know', async () => {
    const store = createMemoryStore();
    await store.set(ROLE_KEY, 'platform_admin');
    await restart(store);
    expect(usePreferenceStore.getState().role).toBeNull();
  });

  it('keeps the language picked on this phone when an account has another', async () => {
    const store = createMemoryStore();
    await usePreferenceStore.getState().chooseLocale(store, 'hi');
    // What the root layout does with an account's saved language.
    await usePreferenceStore.getState().setLocale(store, 'en');
    await restart(store);
    expect(usePreferenceStore.getState().deviceLocale).toBe('hi');
  });

  it('treats an existing install language as the phone language', async () => {
    const store = createMemoryStore();
    await store.set('tp.locale', 'gu');
    await restart(store);
    expect(usePreferenceStore.getState().deviceLocale).toBe('gu');
  });
});
