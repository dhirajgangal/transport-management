import { render, screen } from '@testing-library/react-native';

import '@/i18n';
import app from '../app.json';
import { AnimatedSplash, SPLASH_LOGO } from '@/components/brand/AnimatedSplash';
import { ThemeProvider } from '@/theme/ThemeProvider';
import { darkColors, lightColors } from '@/theme/tokens';

const splash = app.expo.plugins.find((plugin) => Array.isArray(plugin) && plugin[0] === 'expo-splash-screen') as unknown as
  [string, { backgroundColor: string; imageWidth: number; dark: { backgroundColor: string } }];

describe('splash', () => {
  it('hands over from the native screen without a change of colour or logo size', () => {
    expect(splash[1].imageWidth).toBe(SPLASH_LOGO);
    expect(splash[1].backgroundColor.toUpperCase()).toBe(lightColors.background.toUpperCase());
    expect(splash[1].dark.backgroundColor.toUpperCase()).toBe(darkColors.background.toUpperCase());
  });

  it('shows the product name while the session is restored', async () => {
    await render(<ThemeProvider preference="dark"><AnimatedSplash /></ThemeProvider>);
    expect(screen.getByTestId('animated-splash')).toBeTruthy();
    expect(screen.getByText('TransportPro')).toBeTruthy();
  });
});
