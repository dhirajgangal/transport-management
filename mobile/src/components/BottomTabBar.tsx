import { Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { touchTarget } from '@/theme/tokens';

export function BottomTabBar({
  tabs,
  active,
  onChange,
}: {
  tabs: { id: string; label: string; icon: KitIconName }[];
  active: string;
  onChange: (id: string) => void;
}) {
  const { colors } = useTheme();
  const insets = useSafeAreaInsets();
  return (
    <View
      style={{
        flexDirection: 'row',
        backgroundColor: colors.card,
        borderTopWidth: 1,
        borderTopColor: colors.line,
        paddingBottom: Math.max(insets.bottom, 8),
        paddingTop: 8,
      }}
    >
      {tabs.map((tab) => {
        const selected = tab.id === active;
        return (
          <Pressable
            key={tab.id}
            accessibilityRole="tab"
            accessibilityState={{ selected }}
            onPress={() => onChange(tab.id)}
            style={{ flex: 1, minHeight: touchTarget, alignItems: 'center', justifyContent: 'center' }}
          >
            <KitIcon name={tab.icon} size={22} color={selected ? colors.primary : colors.muted} />
            <AppText weight="semibold" style={{ color: selected ? colors.primary : colors.muted, fontSize: 11, marginTop: 4 }}>
              {tab.label}
            </AppText>
          </Pressable>
        );
      })}
    </View>
  );
}
