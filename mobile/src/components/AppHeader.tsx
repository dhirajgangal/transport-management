import { View } from 'react-native';
import { useRouter, type Href } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { IconButton } from '@/components/IconButton';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

export type HeaderAction = { key: string; icon: KitIconName; label: string; onPress: () => void };

export type AppHeaderProps = {
  title: string;
  subtitle?: string;
  /** `false` on root screens, which have nowhere to go back to. */
  back?: boolean;
  /** Used when there is no history, for example after a deep link. */
  fallback?: Href;
  /** Replaces the usual pop, where Back has one fixed destination. */
  onBack?: () => void;
  /** Decorative context icon, shown when there are no actions. */
  icon?: KitIconName;
  actions?: HeaderAction[];
};

/**
 * The one header. Header back, Android back and the iOS gesture all pop the same stack, so a screen's
 * unsaved-changes guard covers each of them.
 */
export function AppHeader({ title, subtitle, back = true, fallback = '/', onBack, icon = 'truck', actions }: AppHeaderProps) {
  const router = useRouter();
  const { t } = useTranslation();
  const { colors } = useTheme();
  return (
    <View
      style={{
        minHeight: layout.headerHeight,
        flexDirection: 'row',
        alignItems: 'center',
        gap: space.md,
        paddingHorizontal: layout.screenPadding,
        paddingTop: space.sm,
        paddingBottom: space.md,
      }}
    >
      {back ? (
        <IconButton
          label={t('common.back')}
          glyph="back"
          onPress={() => {
            if (onBack) {
              onBack();
              return;
            }
            if (router.canGoBack?.() === false) {
              router.replace(fallback);
              return;
            }
            router.back();
          }}
        />
      ) : null}
      <View style={{ flex: 1, minWidth: 0 }}>
        <AppText variant="title" accessibilityRole="header" numberOfLines={2}>
          {title}
        </AppText>
        {subtitle ? (
          <AppText variant="caption" muted numberOfLines={2}>
            {subtitle}
          </AppText>
        ) : null}
      </View>
      {actions && actions.length > 0 ? (
        actions.slice(0, 2).map((action) => (
          <IconButton key={action.key} label={action.label} icon={action.icon} onPress={action.onPress} />
        ))
      ) : (
        // Context only, so it has no tile: a tile is how this header draws its buttons.
        <View accessible={false} importantForAccessibility="no-hide-descendants" pointerEvents="none">
          <KitIcon name={icon} size={20} color={colors.muted} />
        </View>
      )}
    </View>
  );
}
