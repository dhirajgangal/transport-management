import { ActivityIndicator, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';

export function LoadingState({ label }: { label?: string }) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: 12, padding: 24, backgroundColor: colors.background }}>
      <ActivityIndicator color={colors.primaryText} size="large" />
      <AppText style={{ alignSelf: 'stretch', textAlign: 'center' }}>{label ?? t('common.loading')}</AppText>
    </View>
  );
}
