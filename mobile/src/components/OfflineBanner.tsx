import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';

export function OfflineBanner() {
  const state = useConnectivityStore((store) => store.state);
  const { t } = useTranslation();
  const { colors } = useTheme();
  if (state === 'connected') {
    return null;
  }
  const message =
    state === 'offline' ? t('offline.banner') : state === 'restored' ? t('offline.restored') : t('offline.apiDown');
  return (
    <View accessibilityRole="alert" style={{ backgroundColor: colors.soft, paddingHorizontal: 16, paddingVertical: 10 }}>
      <AppText weight="semibold" style={{ color: colors.warning }}>
        {message}
      </AppText>
    </View>
  );
}
