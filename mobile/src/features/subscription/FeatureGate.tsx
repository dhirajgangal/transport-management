import { useEffect } from 'react';
import { AppState, View } from 'react-native';
import { useGlobalSearchParams, usePathname } from 'expo-router';
import { useTranslation } from 'react-i18next';

import { onFeatureRefused } from '@/api/featureRefusal';
import { AppScreen } from '@/components/AppScreen';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import { screenBlocked } from '@/features/subscription/features';
import { useFeatures } from '@/features/subscription/useFeatures';
import { appQueryClient } from '@/session/identityBoundary';
import { useTheme } from '@/theme/ThemeProvider';

const refresh = () => {
  void appQueryClient.invalidateQueries({ predicate: (query) => query.queryKey.includes('entitlements') });
};

/** Covers a form the plan does not include, however it was reached: menu, shortcut or link. */
export function FeatureGate() {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const path = usePathname();
  const params = useGlobalSearchParams();
  const { held } = useFeatures();
  useEffect(() => onFeatureRefused(refresh), []);
  useEffect(() => {
    const subscription = AppState.addEventListener('change', (state) => {
      if (state === 'active') refresh();
    });
    return () => subscription.remove();
  }, []);

  if (!screenBlocked(held, path, params)) return null;
  return (
    <View accessibilityViewIsModal style={{ position: 'absolute', top: 0, right: 0, bottom: 0, left: 0, zIndex: 10, backgroundColor: colors.background }}>
      <AppScreen scroll header={{ title: t('subscription.title') }}>
        <SubscriptionBlockedState code="subscription_feature_denied" />
      </AppScreen>
    </View>
  );
}
