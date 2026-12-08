import type { ReactNode } from 'react';
import { KeyboardAvoidingView, Modal, Pressable, ScrollView, View } from 'react-native';
import { useTranslation } from 'react-i18next';
import Animated, { FadeInDown, useReducedMotion } from 'react-native-reanimated';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppText } from '@/components/AppText';
import { IconButton } from '@/components/IconButton';
import { RevealContext, useRevealScroll } from '@/components/revealError';
import { useTheme } from '@/theme/ThemeProvider';
import { duration } from '@/theme/motion';
import { elevation, radius, space } from '@/theme/tokens';

/** A solid sheet over a dimmed screen. Android back, the close button and the scrim all close it. */
export function BottomSheet({
  visible,
  title,
  onClose,
  header,
  footer,
  children,
}: {
  visible: boolean;
  title: string;
  onClose: () => void;
  /** Stays above the scrolling body, for example a search field. */
  header?: ReactNode;
  footer?: ReactNode;
  children: ReactNode;
}) {
  const { colors } = useTheme();
  const { t } = useTranslation();
  const insets = useSafeAreaInsets();
  const reduced = useReducedMotion();
  const { scroll, reveal, onScroll } = useRevealScroll();
  return (
    <Modal visible={visible} transparent animationType="fade" statusBarTranslucent navigationBarTranslucent onRequestClose={onClose}>
      <KeyboardAvoidingView behavior="padding" style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: colors.scrim }}>
        <Pressable accessible={false} onPress={onClose} style={{ flex: 1 }} />
        <Animated.View
          accessibilityViewIsModal
          entering={reduced ? undefined : FadeInDown.duration(duration.base)}
          style={{ maxHeight: '85%', backgroundColor: colors.card, borderTopLeftRadius: radius.sheet, borderTopRightRadius: radius.sheet, boxShadow: elevation.sheet }}
        >
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: space.md, padding: space.lg, paddingBottom: space.sm }}>
            <AppText variant="title" accessibilityRole="header" style={{ flex: 1 }}>{title}</AppText>
            <IconButton label={t('common.close')} glyph="close" onPress={onClose} />
          </View>
          {header ? <View style={{ paddingHorizontal: space.lg, paddingBottom: space.sm }}>{header}</View> : null}
          <ScrollView ref={scroll} onScroll={onScroll} scrollEventThrottle={32} keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: space.lg, paddingBottom: footer ? space.md : space.lg + insets.bottom, gap: space.md }}>
            <RevealContext.Provider value={reveal}>{children}</RevealContext.Provider>
          </ScrollView>
          {footer ? <View style={{ padding: space.lg, paddingBottom: space.lg + insets.bottom, gap: space.sm, borderTopWidth: 1, borderTopColor: colors.line }}>{footer}</View> : null}
        </Animated.View>
      </KeyboardAvoidingView>
    </Modal>
  );
}
