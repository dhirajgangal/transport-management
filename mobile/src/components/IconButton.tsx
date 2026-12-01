import { AnimatedPressable, type AnimatedPressableProps } from '@/components/AnimatedPressable';
import { Glyph, type GlyphName } from '@/components/Glyph';
import { KitIcon, type KitIconName } from '@/components/KitIcon';
import { useTheme } from '@/theme/ThemeProvider';
import { radius, touchTarget } from '@/theme/tokens';

export function IconButton({
  label,
  glyph,
  icon,
  ...props
}: Omit<AnimatedPressableProps, 'children' | 'style'> & { label: string; glyph?: GlyphName; icon?: KitIconName }) {
  const { colors } = useTheme();
  return (
    <AnimatedPressable
      accessibilityLabel={label}
      hitSlop={4}
      {...props}
      style={{
        width: touchTarget,
        height: touchTarget,
        borderRadius: radius.tile,
        alignItems: 'center',
        justifyContent: 'center',
        backgroundColor: colors.soft,
      }}
    >
      {icon ? <KitIcon name={icon} size={20} color={colors.primaryText} /> : <Glyph name={glyph ?? 'back'} color={colors.primaryText} />}
    </AnimatedPressable>
  );
}
