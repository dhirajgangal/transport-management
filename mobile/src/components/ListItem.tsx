import { Children, isValidElement, type ReactNode } from 'react';
import { View } from 'react-native';
import { Image } from 'expo-image';

import { SpotArt, type Spot } from '@/components/art/spots';
import { AnimatedPressable } from '@/components/AnimatedPressable';
import { AppCard } from '@/components/AppCard';
import { AppText } from '@/components/AppText';
import { CountBadge } from '@/components/CountBadge';
import { Glyph } from '@/components/Glyph';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { Pop } from '@/components/Motion';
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
  badge,
  image,
  art,
  right,
  selected,
  radio,
  onPress,
}: {
  title: string;
  subtitle?: string;
  detail?: string;
  icon?: KitIconName;
  /** An unread count drawn on the icon. */
  badge?: number;
  /** A bundled image, for example kit artwork. */
  image?: number;
  /** A small colour drawing in place of the line icon. */
  art?: Spot;
  right?: ReactNode;
  /** Makes the row a choice: it shows a check instead of a chevron. */
  selected?: boolean;
  /** One of a set where the choice takes effect at once: announced as a radio button. */
  radio?: boolean;
  onPress?: () => void;
}) {
  const { colors } = useTheme();
  const content = (
    <View style={{ minHeight: touchTarget, flexDirection: 'row', alignItems: 'center', gap: space.md, paddingHorizontal: layout.cardPadding, paddingVertical: space.md }}>
      {icon || image || art ? (
        <View style={{ width: layout.iconTile, height: layout.iconTile, borderRadius: radius.input, backgroundColor: colors.soft, alignItems: 'center', justifyContent: 'center' }}>
          {art ? (
            <SpotArt name={art} size={36} />
          ) : image ? (
            <Image source={image} style={{ width: 32, height: 32 }} contentFit="contain" accessible={false} />
          ) : (
            <KitIcon name={icon as KitIconName} size={iconSize.sm} color={colors.primaryText} />
          )}
          <CountBadge count={badge ?? 0} />
        </View>
      ) : null}
      <View style={{ flex: 1, minWidth: 0 }}>
        <AppText weight="semibold" numberOfLines={3}>{title}</AppText>
        {subtitle ? <AppText variant="caption" muted numberOfLines={3}>{subtitle}</AppText> : null}
        {detail ? <AppText variant="caption" muted numberOfLines={3}>{detail}</AppText> : null}
      </View>
      {right ? <View style={{ alignSelf: 'center', flexShrink: 0 }}>{right}</View> : null}
      {selected === true ? <Pop><Glyph name="check" color={colors.primaryText} /></Pop> : null}
      {selected === undefined && onPress ? <Glyph name="forward" size={16} color={colors.muted} /> : null}
    </View>
  );
  if (!onPress) {
    return content;
  }
  return (
    <AnimatedPressable
      scale="card"
      feedback={radio ? 'selection' : undefined}
      accessibilityRole={radio ? 'radio' : 'button'}
      accessibilityLabel={radio ? [title, subtitle].filter(Boolean).join(', ') : undefined}
      accessibilityState={selected === undefined ? undefined : radio ? { selected, checked: selected } : { selected }}
      onPress={onPress}
    >
      {content}
    </AnimatedPressable>
  );
}
