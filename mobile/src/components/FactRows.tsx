import { View } from 'react-native';

import { AppText } from '@/components/AppText';
import { space } from '@/theme/tokens';

export type Fact = { label: string; value: string };

const isAmount = (value: string) => /^-?₹/.test(value);

/** Label on the left, figure on the right. Empty values are left out; both sides wrap. */
export function FactRows({ facts }: { facts: Fact[] }) {
  return (
    <View style={{ gap: space.sm }}>
      {facts.filter((fact) => fact.value !== '').map((fact) => (
        <View key={fact.label} accessible style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
          <AppText muted style={{ flex: 1 }}>{fact.label}</AppText>
          {/* Amounts read a step above other facts. */}
          <AppText variant={isAmount(fact.value) ? 'heading' : 'body'} weight={isAmount(fact.value) ? 'bold' : 'semibold'} tabular style={{ flex: 1, textAlign: 'right' }}>{fact.value}</AppText>
        </View>
      ))}
    </View>
  );
}
