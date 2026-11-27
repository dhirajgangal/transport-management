import { View } from 'react-native';
import { useTranslation } from 'react-i18next';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { KitIcon } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';

export function PermissionDeniedState({ onBack, partner = false }: { onBack?: () => void; partner?: boolean }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <View style={{ gap: 16 }}>
      <AppCard style={{ alignItems: 'center', gap: 10, paddingVertical: 28 }}>
        <View style={{ width: 64, height: 64, borderRadius: 18, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          <KitIcon name="settings" size={28} color={colors.primary} />
        </View>
        <AppText weight="bold" style={{ fontSize: 20, textAlign: 'center' }}>
          {t('denied.title')}
        </AppText>
        <AppText muted style={{ textAlign: 'center' }}>{partner ? t('denied.partner') : t('denied.body')}</AppText>
      </AppCard>
      {onBack ? <AppButton label={t('denied.back')} trailing="›" onPress={onBack} /> : null}
    </View>
  );
}
