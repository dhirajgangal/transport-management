import { useEffect } from 'react';
import { ActivityIndicator, StyleSheet, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import Animated, { useAnimatedStyle, useReducedMotion, useSharedValue, withSpring } from 'react-native-reanimated';
import { useTranslation } from 'react-i18next';

import { AppText } from '@/components/AppText';
import { BrandMark } from '@/components/brand/BrandMark';
import { Appear } from '@/components/Motion';
import { useTheme } from '@/theme/ThemeProvider';
import { spring } from '@/theme/motion';
import { space } from '@/theme/tokens';

/** The same width as `imageWidth` in app.json, so the logo does not change size at hand-over. */
export const SPLASH_LOGO = 120;

/**
 * Continues the native launch screen: same background, same logo, same place (the middle of the
 * whole window). Only then does the logo lift a little while the name fades in. It holds nothing
 * back: it is on screen only while the session is being restored.
 */
export function AnimatedSplash() {
  const { t } = useTranslation();
  const { colors, scheme } = useTheme();
  const reduced = useReducedMotion();
  const lift = useSharedValue(0);
  useEffect(() => {
    if (!reduced) lift.value = withSpring(-12, spring.pop);
  }, [lift, reduced]);
  const logo = useAnimatedStyle(() => ({ transform: [{ translateY: lift.value }] }));
  return (
    <View testID="animated-splash" style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={scheme === 'dark' ? 'light' : 'dark'} />
      <View style={[StyleSheet.absoluteFill, { alignItems: 'center', justifyContent: 'center' }]}>
        <Animated.View style={logo}>
          <BrandMark size={SPLASH_LOGO} />
        </Animated.View>
      </View>
      <View style={{ position: 'absolute', left: space.lg, right: space.lg, top: '50%', marginTop: SPLASH_LOGO / 2 + space.md }}>
        <Appear index={1} style={{ alignItems: 'center', gap: space.sm }}>
          <AppText variant="display" accessibilityRole="header" style={{ textAlign: 'center' }}>{t('welcome.title')}</AppText>
          <AppText muted style={{ textAlign: 'center' }}>{t('welcome.subtitle')}</AppText>
          <ActivityIndicator color={colors.primaryText} accessibilityLabel={t('session.restoring')} style={{ marginTop: space.lg }} />
        </Appear>
      </View>
    </View>
  );
}
