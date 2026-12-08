import { useState, type ReactNode } from 'react';
import { View } from 'react-native';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { Glyph } from '@/components/Glyph';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space, touchTarget } from '@/theme/tokens';

/**
 * Optional fields, closed until asked for. The values live in the form, so closing it loses nothing.
 * It opens by itself when something inside needs attention.
 */
export function MoreSection({ label, summary, forceOpen = false, children }: {
  label: string;
  /** What is already filled in, shown while closed. */
  summary?: string;
  forceOpen?: boolean;
  children: ReactNode;
}) {
  const { colors } = useTheme();
  const [chosen, setChosen] = useState(false);
  const open = chosen || forceOpen;
  return (
    <AppCard style={{ gap: layout.stackGap }}>
      <AnimatedPressable
        accessibilityRole="button"
        accessibilityState={{ expanded: open }}
        accessibilityLabel={label}
        onPress={() => setChosen(!open)}
        style={{ minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: space.sm }}
      >
        <View style={{ flex: 1 }}>
          <AppText variant="label">{label}</AppText>
          {!open && summary ? <AppText variant="caption" muted>{summary}</AppText> : null}
        </View>
        <Glyph name={open ? 'close' : 'plus'} size={18} color={colors.primaryText} />
      </AnimatedPressable>
      {open ? children : null}
    </AppCard>
  );
}
