import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { StateCard } from '@/components/StateCard';
import { layout } from '@/theme/tokens';

export function PermissionDeniedState({ onBack, partner = false }: { onBack?: () => void; partner?: boolean }) {
  const { t } = useTranslation();
  return (
    <View style={{ gap: layout.stackGap }}>
      <StateCard icon="settings" title={t('denied.title')} body={partner ? t('denied.partner') : t('denied.body')} />
      {onBack ? <AppButton label={t('denied.back')} trailing="›" onPress={onBack} /> : null}
    </View>
  );
}
