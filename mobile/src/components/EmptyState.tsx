import { View } from 'react-native';

import { SectionHeader } from '@/components/SectionHeader';

export function EmptyState({ title, body }: { title: string; body: string }) {
  return (
    <View style={{ paddingVertical: 12, gap: 8 }}>
      <SectionHeader title={title} subtitle={body} />
    </View>
  );
}
