import { ActivityIndicator, View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { Illustration } from '@/components/Illustration';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

export function LoadingState({ label }: { label?: string }) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  return (
    <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', gap: space.md, padding: space.xxl, backgroundColor: colors.background }}>
      <Illustration scene="loading" />
      <ActivityIndicator color={colors.primaryText} size="large" />
      <AppText style={{ alignSelf: 'stretch', textAlign: 'center' }}>{label ?? t('common.loading')}</AppText>
    </View>
  );
}
