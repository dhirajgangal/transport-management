/// <reference types="jest" />
/** Every text colour keeps 4.5:1 on every surface it is used on, in both themes. Computed, not seen. */
import { darkColors, heroGradient, lightColors } from '@/theme/tokens';

function luminance(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((at) => {
    const channel = parseInt(hex.slice(at, at + 2), 16) / 255;
    return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
  const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (high + 0.05) / (low + 0.05);
}

describe.each([['light', lightColors], ['dark', darkColors]] as const)('%s theme contrast', (_name, colors) => {
  it.each(['text', 'muted', 'primaryText', 'success', 'warning', 'error'] as const)('%s on every surface', (ink) => {
    for (const surface of ['background', 'card', 'soft'] as const) {
      expect([surface, contrast(colors[ink], colors[surface]) >= 4.5]).toEqual([surface, true]);
    }
  });

  it('keeps white text readable on filled buttons and the hero', () => {
    for (const fill of [colors.primary, colors.danger, ...heroGradient]) {
      expect([fill, contrast(colors.onPrimary, fill) >= 4.5]).toEqual([fill, true]);
    }
  });
});
