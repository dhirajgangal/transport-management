import { type ReactNode } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, View, type ViewProps } from 'react-native';
import { SafeAreaView, type Edges } from 'react-native-safe-area-context';
import { StatusBar } from 'expo-status-bar';

import { useTheme } from '@/theme/ThemeProvider';

export function AppScreen({
  children,
  scroll = false,
  footer,
  edges = ['top', 'bottom'],
}: ViewProps & { scroll?: boolean; footer?: ReactNode; edges?: Edges }) {
  const { colors, scheme } = useTheme();
  const body = scroll ? (
    <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 18, gap: 16, flexGrow: 1 }}>
      {children}
    </ScrollView>
  ) : (
    <View style={{ flex: 1, padding: 18, gap: 16 }}>{children}</View>
  );
  return (
    <SafeAreaView edges={edges} style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={scheme === 'dark' ? 'light' : 'dark'} />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        {body}
        {footer ? <View style={{ padding: 18, paddingTop: 0 }}>{footer}</View> : null}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
