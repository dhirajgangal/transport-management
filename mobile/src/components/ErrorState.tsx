import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { StateCard } from '@/components/StateCard';
import { layout } from '@/theme/tokens';

export function ErrorState({ onRetry }: { onRetry?: () => void }) {
  const { t } = useTranslation();
  return (
    <View style={{ gap: layout.stackGap }}>
      <StateCard icon="offline" tone="error" title={t('error.title')} body={t('error.body')} />
      {onRetry ? <AppButton label={t('common.retry')} trailing="›" onPress={onRetry} /> : null}
    </View>
  );
}
