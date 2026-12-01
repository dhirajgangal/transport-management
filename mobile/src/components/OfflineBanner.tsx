import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

const RESTORED_MS = 4000;

/** Sits under the header, never over the status bar. "Restored" goes away by itself. */
export function OfflineBanner() {
  const state = useConnectivityStore((store) => store.state);
  const { t } = useTranslation();
  const { colors } = useTheme();
  const [restoredSeen, setRestoredSeen] = useState(false);
  useEffect(() => {
    if (state !== 'restored') {
      return;
    }
    const timer = setTimeout(() => setRestoredSeen(true), RESTORED_MS);
    return () => {
      clearTimeout(timer);
      setRestoredSeen(false);
    };
  }, [state]);
  if (state === 'connected' || (state === 'restored' && restoredSeen)) {
    return null;
  }
  const message =
    state === 'offline' ? t('offline.banner') : state === 'restored' ? t('offline.restored') : t('offline.apiDown');
  return (
    <View accessibilityRole="alert" style={{ backgroundColor: colors.soft, paddingHorizontal: layout.screenPadding, paddingVertical: space.sm }}>
      <AppText variant="label" style={{ color: state === 'restored' ? colors.success : colors.warning }}>
        {message}
      </AppText>
    </View>
  );
}
