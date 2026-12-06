import { requireOptionalNativeModule } from 'expo';

import type { ColorSchemeName } from '@/theme/tokens';

/** `modules/system-bars`, Android only: absent on iOS, in tests and in an older build. */
const bars = requireOptionalNativeModule<{ setNavigationBar: (dark: boolean) => Promise<void> }>('SystemBars');

export function paintNavigationBar(scheme: ColorSchemeName): void {
  void bars?.setNavigationBar(scheme === 'dark').catch(() => undefined);
}
