import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppText } from '@/components/AppText';

export function PermissionDeniedState({ onBack, partner = false }: { onBack?: () => void; partner?: boolean }) {
  const { t } = useTranslation();
  return (
    <View style={{ gap: 16 }}>
      <AppText weight="bold" style={{ fontSize: 28 }}>
        {t('denied.title')}
      </AppText>
      <AppText muted>{partner ? t('denied.partner') : t('denied.body')}</AppText>
      {onBack ? <AppButton label={t('denied.back')} onPress={onBack} /> : null}
    </View>
  );
}
