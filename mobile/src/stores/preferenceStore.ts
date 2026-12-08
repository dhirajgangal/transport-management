import { create } from 'zustand';

import { normalizeLocale, type LocaleCode } from '@/i18n/resources';
import { LOCALE_KEY, DEVICE_LOCALE_KEY, THEME_KEY, type KeyValueStore } from '@/security/memoryStore';
import type { ThemePreference } from '@/theme/tokens';

/** The first signed-out screen still owed. There is no role to choose: the server decides it after sign-in. */
export function signedOutStart(state: { languageChosen: boolean }): '/language' | '/login' {
  return state.languageChosen ? '/login' : '/language';
}

type PreferenceState = {
  locale: LocaleCode;
  languageChosen: boolean;
  /** This phone's language. It controls the screen for every account and never changes one by itself. */
  deviceLocale: LocaleCode | null;
  chooseLocale: (store: KeyValueStore, locale: LocaleCode) => Promise<void>;
  theme: ThemePreference;
  hydrated: boolean;
  hydrate: (store: KeyValueStore, deviceLocale: string | null) => Promise<void>;
  setLocale: (store: KeyValueStore, locale: LocaleCode) => Promise<void>;
  setTheme: (store: KeyValueStore, theme: ThemePreference) => Promise<void>;
};

function isTheme(value: string | null): value is ThemePreference {
  return value === 'light' || value === 'dark' || value === 'system';
}

export const usePreferenceStore = create<PreferenceState>((set) => ({
  locale: 'en',
  languageChosen: false,
  deviceLocale: null,
  async chooseLocale(store, locale) {
    await store.set(LOCALE_KEY, locale);
    await store.set(DEVICE_LOCALE_KEY, locale);
    set({ locale, languageChosen: true, deviceLocale: locale });
  },
  theme: 'system',
  hydrated: false,
  async hydrate(store, deviceLocale) {
    const storedLocale = await store.get(LOCALE_KEY);
    const storedTheme = await store.get(THEME_KEY);
    // An install from before this key existed keeps the language it was already showing.
    const picked = (await store.get(DEVICE_LOCALE_KEY)) ?? storedLocale;
    set({
      deviceLocale: picked ? normalizeLocale(picked) : null,
      languageChosen: Boolean(storedLocale),
      locale: storedLocale ? normalizeLocale(storedLocale) : normalizeLocale(deviceLocale),
      theme: isTheme(storedTheme) ? storedTheme : 'system',
      hydrated: true,
    });
  },
  async setLocale(store, locale) {
    await store.set(LOCALE_KEY, locale);
    set({ locale, languageChosen: true });
  },
  async setTheme(store, theme) {
    await store.set(THEME_KEY, theme);
    set({ theme });
  },
}));
