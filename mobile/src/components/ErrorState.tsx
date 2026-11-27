import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';
import { useTheme } from '@/theme/ThemeProvider';

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <View style={{ gap: 16, padding: 8 }}>
      <AppText weight="bold" style={{ fontSize: 28, color: colors.error }}>
        {t('error.title')}
      </AppText>
      <AppText muted>{t('error.body')}</AppText>
      {onRetry ? <AppButton label={t('common.retry')} onPress={onRetry} /> : null}
    </View>
  );
}
