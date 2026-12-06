import { act, fireEvent, render, screen } from '@testing-library/react-native';

import '@/i18n';
import { ThemeScreen } from '@/features/preferences/ThemeScreen';
import { secureStore } from '@/security/secureStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { ThemeProvider } from '@/theme/ThemeProvider';
import { resolveScheme } from '@/theme/tokens';
import { SafeAreaProvider } from 'react-native-safe-area-context';

jest.mock('@/security/secureStore', () => {
  const kept = new Map<string, string>();
  return {
    secureStore: {
      get: async (key: string) => kept.get(key) ?? null,
      set: async (key: string, value: string) => void kept.set(key, value),
      remove: async (key: string) => void kept.delete(key),
    },
  };
});

const metrics = { frame: { x: 0, y: 0, width: 360, height: 800 }, insets: { top: 0, left: 0, right: 0, bottom: 0 } };

describe('appearance', () => {
  it('follows the phone only when System is chosen', () => {
    expect(resolveScheme('system', 'dark')).toBe('dark');
    expect(resolveScheme('system', 'light')).toBe('light');
    expect(resolveScheme('light', 'dark')).toBe('light');
    expect(resolveScheme('dark', 'light')).toBe('dark');
  });

  it('marks the chosen row and keeps the choice on the device', async () => {
    await render(<SafeAreaProvider initialMetrics={metrics}><ThemeProvider preference="system"><ThemeScreen /></ThemeProvider></SafeAreaProvider>);
    await act(async () => {
      await fireEvent.press(screen.getByRole('radio', { name: /^Dark,/ }));
    });
    expect(usePreferenceStore.getState().theme).toBe('dark');
    expect(screen.getByRole('radio', { name: /^Dark,/ })).toBeSelected();
    expect(screen.getByRole('radio', { name: /^Light,/ })).not.toBeSelected();
    // A restart reads the same value back.
    usePreferenceStore.setState({ theme: 'system' });
    await act(async () => {
      await usePreferenceStore.getState().hydrate(secureStore, 'en');
    });
    expect(usePreferenceStore.getState().theme).toBe('dark');
  });
});
