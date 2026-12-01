import { Children, isValidElement, type ReactNode } from 'react';
import { View } from 'react-native';
import { Image } from 'expo-image';

import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { Glyph } from '@/components/Glyph';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { iconSize, layout, radius, space, touchTarget } from '@/theme/tokens';

/** One card holding several rows, as the kit draws every list. */
export function ListGroup({ children }: { children: ReactNode }) {
  const { colors } = useTheme();
  const rows = Children.toArray(children).filter(isValidElement);
  return (
    <AppCard style={{ padding: 0, overflow: 'hidden' }}>
      {rows.map((row, index) => (
        <View key={row.key ?? index} style={{ borderTopWidth: index === 0 ? 0 : 1, borderTopColor: colors.line }}>
          {row}
        </View>
      ))}
    </AppCard>
  );
}

/** Gives one virtualised list row its share of the grouped card. */
export function GroupedRow({ index, count, children }: { index: number; count: number; children: ReactNode }) {
  const { colors } = useTheme();
  const first = index === 0;
  const last = index === count - 1;
  return (
    <View
      style={{
        overflow: 'hidden',
        backgroundColor: colors.card,
        borderColor: colors.line,
        borderLeftWidth: 1,
        borderRightWidth: 1,
        borderTopWidth: 1,
        borderBottomWidth: last ? 1 : 0,
        borderTopLeftRadius: first ? radius.card : 0,
        borderTopRightRadius: first ? radius.card : 0,
        borderBottomLeftRadius: last ? radius.card : 0,
        borderBottomRightRadius: last ? radius.card : 0,
      }}
    >
      {children}
    </View>
  );
}

export function ListItem({
  title,
  subtitle,
  detail,
  icon,
  image,
  right,
  selected,
  onPress,
}: {
  title: string;
  subtitle?: string;
  detail?: string;
  icon?: KitIconName;
  /** A bundled image, for example kit artwork. */
  image?: number;
  right?: ReactNode;
  /** Makes the row a choice: it shows a check instead of a chevron. */
  selected?: boolean;
  onPress?: () => void;
}) {
  const { colors } = useTheme();
  const content = (
    <View style={{ minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: layout.cardPadding, paddingVertical: space.md }}>
      {icon || image ? (
        <View style={{ width: layout.iconTile, height: layout.iconTile, borderRadius: radius.input, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          {image ? (
            <Image source={image} style={{ width: 32, height: 32 }} contentFit="contain" accessible={false} />
          ) : (
            <KitIcon name={icon as KitIconName} size={iconSize.sm} color={colors.primaryText} />
          )}
        </View>
      ) : null}
      <View style={{ flex: 1, minWidth: 0 }}>
        <AppText weight="semibold" numberOfLines={3}>{title}</AppText>
        {subtitle ? <AppText variant="caption" muted numberOfLines={3}>{subtitle}</AppText> : null}
        {detail ? <AppText variant="caption" muted numberOfLines={3}>{detail}</AppText> : null}
      </View>
      {right ? <View style={{ alignSelf: 'center', flexShrink: 0 }}>{right}</View> : null}
      {selected === true ? <Glyph name="check" color={colors.primaryText} /> : null}
      {selected === undefined && onPress ? <Glyph name="forward" size={16} color={colors.muted} /> : null}
    </View>
  );
  if (!onPress) {
    return content;
  }
  return (
    <AnimatedPressable scale="card" onPress={onPress} accessibilityState={selected === undefined ? undefined : { selected }}>
      {content}
    </AnimatedPressable>
  );
}
