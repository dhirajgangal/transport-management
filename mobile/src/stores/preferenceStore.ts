import { create } from 'zustand';

import { normalizeLocale, type LocaleCode } from '@/i18n/resources';
import { LOCALE_KEY, THEME_KEY, type KeyValueStore } from '@/security/memoryStore';
import type { ThemePreference } from '@/theme/tokens';

type PreferenceState = {
  locale: LocaleCode;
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
  theme: 'system',
  hydrated: false,
  async hydrate(store, deviceLocale) {
    const storedLocale = await store.get(LOCALE_KEY);
    const storedTheme = await store.get(THEME_KEY);
    set({
      locale: storedLocale ? normalizeLocale(storedLocale) : normalizeLocale(deviceLocale),
      theme: isTheme(storedTheme) ? storedTheme : 'system',
      hydrated: true,
    });
  },
  async setLocale(store, locale) {
    await store.set(LOCALE_KEY, locale);
    set({ locale });
  },
  async setTheme(store, theme) {
    await store.set(THEME_KEY, theme);
    set({ theme });
  },
}));
