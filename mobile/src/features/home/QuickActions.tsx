import { View } from 'react-native';

import { SpotArt, type Spot } from '@/components/art/spots';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppText } from '@/components/AppText';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, radius, space } from '@/theme/tokens';

export type Tile = { key: string; label: string; art?: Spot; icon?: KitIconName; onPress: () => void };

/** Four to a row unless told otherwise. Colour drawings for entry actions, line icons for module links. */
export function TileGrid({ tiles, columns = 4, large = false }: { tiles: Tile[]; columns?: 2 | 4; large?: boolean }) {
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
            style={{ flexGrow: 1, minHeight: large ? 128 : 88, alignItems: 'center', justifyContent: 'center', gap: space.sm, paddingVertical: space.md, paddingHorizontal: 2, borderRadius: radius.tile, backgroundColor: colors.card, borderWidth: 1, borderColor: colors.line }}
          >
            {tile.art ? (
              <SpotArt name={tile.art} size={large ? iconSize.module * 1.5 : iconSize.module} />
            ) : (
              <KitIcon name={tile.icon ?? 'home'} size={iconSize.lg} color={colors.primaryText} />
            )}
            <AppText variant={large ? 'body' : 'caption'} weight="semibold" numberOfLines={2} style={{ alignSelf: 'stretch', textAlign: 'center' }}>{tile.label}</AppText>
          </AnimatedPressable>
        </View>
      ))}
    </View>
  );
}
