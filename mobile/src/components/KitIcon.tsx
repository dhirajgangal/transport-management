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
      <Path fill={color} d={icon.d} />
    </Svg>
  );
}

export type { KitIconName };
