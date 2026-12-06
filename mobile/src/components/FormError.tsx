import { useEffect } from 'react';

import { AppText } from '@/components/AppText';
import { Appear } from '@/components/Motion';
import { haptic } from '@/motion/haptics';
import { useTheme } from '@/theme/ThemeProvider';

/** The reason a form was refused: announced, with one haptic each time the reason changes. */
export function FormError({ text }: { text: string | null }) {
  const { colors } = useTheme();
  useEffect(() => {
    if (text) haptic('error');
  }, [text]);
  return text ? (
    <Appear key={text}>
      <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{text}</AppText>
    </Appear>
  ) : null;
}
