import { View } from 'react-native';
import { Image } from 'expo-image';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, radius, space } from '@/theme/tokens';

export type Tile = { key: string; label: string; image?: number; icon?: KitIconName; onPress: () => void };

/** Four to a row unless told otherwise. Kit artwork for entry actions, line icons for module links. */
export function TileGrid({ tiles, columns = 4 }: { tiles: Tile[]; columns?: 2 | 4 }) {
  const { colors } = useTheme();
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginHorizontal: -space.xs, rowGap: space.sm }}>
      {tiles.map((tile) => (
        <View key={tile.key} style={{ width: columns === 2 ? '50%' : '25%', paddingHorizontal: space.xs }}>
          <AnimatedPressable
            scale="card"
            feedback="selection"
            accessibilityLabel={tile.label}
            onPress={tile.onPress}
            style={{ flexGrow: 1, minHeight: 88, alignItems: 'center', justifyContent: 'center', gap: space.sm, paddingVertical: space.md, paddingHorizontal: 2, borderRadius: radius.tile, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line }}
          >
            {tile.image ? (
              <Image source={tile.image} contentFit="contain" accessible={false} style={{ width: iconSize.module, height: iconSize.module }} />
            ) : (
              <KitIcon name={tile.icon ?? 'home'} size={iconSize.lg} color={colors.primaryText} />
            )}
            <AppText variant="caption" weight="semibold" numberOfLines={2} style={{ alignSelf: 'stretch', textAlign: 'center' }}>{tile.label}</AppText>
          </AnimatedPressable>
        </View>
      ))}
    </View>
  );
}
