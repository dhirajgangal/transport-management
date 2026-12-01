import type { ReactElement, ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View, type RefreshControlProps, type ViewProps } from 'react-native';
import { useSafeAreaInsets, type Edge } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { AppHeader, type AppHeaderProps } from '@/components/AppHeader';
import { OfflineBanner } from '@/components/OfflineBanner';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';

/**
 * The screen container. It owns the status bar, the safe areas, the fixed header, the connection
 * banner, the keyboard and the footer, so content never runs under the status bar.
 */
export function AppScreen({
  children,
  header,
  headerContent,
  scroll = false,
  padded = true,
  footer,
  refreshControl,
  edges = ['top', 'bottom'],
}: ViewProps & {
  header?: AppHeaderProps;
  /** Replaces the standard header, for a screen whose header is a greeting. */
  headerContent?: ReactNode;
  scroll?: boolean;
  /** `false` when the body is a list that sets its own padding. */
  padded?: boolean;
  footer?: ReactNode;
  refreshControl?: ReactElement<RefreshControlProps>;
  /** Tab screens leave out `bottom`: the tab bar already covers that inset. */
  edges?: Edge[];
}) {
  const { colors, scheme } = useTheme();
  const insets = useSafeAreaInsets();
  const top = edges.includes('top') ? insets.top : 0;
  const bottom = edges.includes('bottom') ? insets.bottom : 0;
  const hasHeader = header !== undefined || headerContent !== undefined;
  const padding = padded ? layout.screenPadding : 0;
  const body = scroll ? (
    <ScrollView
      style={{ flex: 1 }}
      refreshControl={refreshControl}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ padding, paddingBottom: padding + (footer ? 0 : bottom), gap: layout.stackGap }}
    >
      {children}
    </ScrollView>
  ) : (
    <View style={{ flex: 1, padding, paddingBottom: padding + (footer ? 0 : bottom), gap: layout.stackGap }}>{children}</View>
  );
  return (
    <View style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={scheme === 'dark' ? 'light' : 'dark'} />
      <View
        style={{
          paddingTop: top,
          backgroundColor: hasHeader ? colors.card : colors.background,
          borderBottomWidth: hasHeader ? 1 : 0,
          borderBottomColor: colors.line,
        }}
      >
        {headerContent ?? (header ? <AppHeader {...header} /> : null)}
      </View>
      <OfflineBanner />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        {body}
        {footer ? (
          <View
            style={{
              paddingHorizontal: layout.screenPadding,
              paddingTop: space.sm,
              paddingBottom: space.md + bottom,
              gap: space.sm,
              backgroundColor: colors.card,
              borderTopWidth: 1,
              borderTopColor: colors.line,
            }}
          >
            {footer}
          </View>
        ) : null}
      </KeyboardAvoidingView>
    </View>
  );
}
