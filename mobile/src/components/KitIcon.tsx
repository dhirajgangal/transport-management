import Svg, { Path } from 'react-native-svg';

import { kitIcons, type KitIconName } from '@/components/kitIcons';

export function KitIcon({
  name,
  size = 22,
  color,
}: {
  name: KitIconName;
  size?: number;
  color: string;
}) {
  const icon = kitIcons[name];
  return (
    <Svg width={size} height={size} viewBox={icon.view}>
      {/* The kit's 24-unit icons are line drawings; the others are filled shapes. */}
      {icon.view === '0 0 24 24' ? (
        <Path d={icon.d} fill="none" stroke={color} strokeWidth={1.8} strokeLinecap="round" strokeLinejoin="round" />
      ) : (
        <Path fill={color} d={icon.d} />
      )}
    </Svg>
  );
}

export type { KitIconName };
