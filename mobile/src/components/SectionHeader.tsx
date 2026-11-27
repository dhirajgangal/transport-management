import { View } from 'react-native';

import { AppText } from '@/components/AppText';

export function SectionHeader({ title, subtitle }: { title: string; subtitle?: string }) {
  return (
    <View style={{ gap: 4, paddingVertical: 8 }}>
      <AppText weight="bold" style={{ fontSize: 20 }}>
        {title}
      </AppText>
      {subtitle ? <AppText muted>{subtitle}</AppText> : null}
    </View>
  );
}
