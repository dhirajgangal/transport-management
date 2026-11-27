import { useState, type ReactNode } from 'react';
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
  const [footerHeight, setFooterHeight] = useState(0);
  const body = scroll ? (
    <ScrollView
      style={{ flex: 1, marginBottom: footerHeight }}
      keyboardShouldPersistTaps="handled"
      contentContainerStyle={{ padding: 18, gap: 16 }}
    >
      {children}
    </ScrollView>
  ) : (
    <View style={{ flex: 1, padding: 18, gap: 16, marginBottom: footerHeight }}>{children}</View>
  );
  return (
    <SafeAreaView edges={edges} style={{ flex: 1, backgroundColor: colors.background }}>
      <StatusBar style={scheme === 'dark' ? 'light' : 'dark'} />
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        {body}
        {footer ? (
          <View
            onLayout={(event) => {
              const next = Math.ceil(event.nativeEvent.layout.height);
              setFooterHeight((current) => (current === next ? current : next));
            }}
            style={{
              position: 'absolute',
              left: 0,
              right: 0,
              bottom: 0,
              zIndex: 2,
              paddingHorizontal: 18,
              paddingTop: 8,
              paddingBottom: 12,
              backgroundColor: colors.background,
              borderTopWidth: 1,
              borderTopColor: colors.line,
            }}
          >
            {footer}
          </View>
        ) : null}
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}
