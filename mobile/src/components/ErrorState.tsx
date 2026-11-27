import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <View style={{ gap: 16 }}>
      <AppCard style={{ alignItems: 'center', gap: 10, paddingVertical: 28 }}>
        <View style={{ width: 64, height: 64, borderRadius: 18, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          <KitIcon name="maintenance" size={28} color={colors.error} />
        </View>
        <AppText weight="bold" style={{ fontSize: 20, textAlign: 'center', color: colors.error }}>
          {t('error.title')}
        </AppText>
        <AppText muted style={{ textAlign: 'center' }}>{t('error.body')}</AppText>
      </AppCard>
      {onRetry ? <AppButton label={t('common.retry')} trailing="›" onPress={onRetry} /> : null}
    </View>
  );
}
