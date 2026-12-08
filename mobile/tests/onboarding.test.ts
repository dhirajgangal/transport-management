import { createMemoryStore } from '@/security/memoryStore';
import { signedOutStart, usePreferenceStore } from '@/stores/preferenceStore';

const restart = async (store: ReturnType<typeof createMemoryStore>) => {
  usePreferenceStore.setState({ languageChosen: false, hydrated: false });
  await usePreferenceStore.getState().hydrate(store, 'en');
  return signedOutStart(usePreferenceStore.getState());
};

describe('first-run onboarding', () => {
  it('asks for the language once, then goes to the one sign-in screen with no role question', async () => {
    const store = createMemoryStore();
    expect(await restart(store)).toBe('/language');
    await usePreferenceStore.getState().setLocale(store, 'gu');
    expect(await restart(store)).toBe('/login');
    expect(usePreferenceStore.getState().locale).toBe('gu');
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
