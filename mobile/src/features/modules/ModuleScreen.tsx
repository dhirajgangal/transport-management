import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { useSessionStore } from '@/stores/sessionStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

export function ModuleScreen({
  titleKey,
  icon,
  restricted,
}: {
  titleKey: 'modules.vehicles' | 'modules.drivers' | 'modules.trips' | 'modules.diesel' | 'modules.expenses' | 'modules.parties' | 'modules.fuel' | 'nav.accounts';
  icon: KitIconName;
  restricted?: boolean;
}) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const role = useSessionStore((state) => state.active?.role ?? '');
  const blocked = restricted === true || (role === 'driver' && (titleKey === 'modules.parties' || titleKey === 'nav.accounts'));

  return (
    <AppScreen edges={['top']}>
      {blocked ? (
        <PermissionDeniedState onBack={() => router.back()} />
      ) : (
        <View style={{ gap: space.lg }}>
          <View style={{ width: 56, height: 56, borderRadius: 18, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
            <KitIcon name={icon} size={26} color={colors.primaryText} />
          </View>
          <AppText variant="display">
            {t(titleKey)}
          </AppText>
          <AppText muted>{t('modules.pending')}</AppText>
        </View>
      )}
    </AppScreen>
  );
}
